<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Application\RenderedEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Szablony e-maili (plik 02, rozdział 16; plan etapu B, 5.7): temat i treść, znaczniki, podgląd, powrót do tekstu domyślnego.
final class TemplateController
{
    private const int MAX_SUBJECT = 255;

    private const int MAX_BODY = 20000;

    public function index(EmailTemplates $templates): View
    {
        $rows = [];
        foreach ($templates->keys() as $key) {
            $rows[$key] = ['label' => $templates->label($key)] + $templates->get($key);
        }

        return view('office::templates.index', ['templates' => $rows]);
    }

    public function edit(string $key, EmailTemplates $templates): View
    {
        abort_unless(in_array($key, $templates->keys(), true), 404);
        $template = $templates->get($key);

        return view('office::templates.edit', [
            'key' => $key,
            'label' => $templates->label($key),
            'subject' => $template['subject'],
            'body' => $template['body'],
            'overridden' => $template['overridden'],
            'preview' => self::preview($template['subject'], $template['body']),
        ]);
    }

    // POST: "akcja" = "podglad" pokazuje wpisany tekst bez zapisu, każda inna wartość zapisuje.
    public function update(Request $request, string $key, EmailTemplates $templates, AuditLog $auditLog): View|RedirectResponse
    {
        abort_unless(in_array($key, $templates->keys(), true), 404);
        $validator = Validator::make($request->only('temat', 'tresc'), [
            'temat' => ['required', 'string', 'max:' . self::MAX_SUBJECT],
            'tresc' => ['required', 'string', 'max:' . self::MAX_BODY],
        ], ProfileController::messages());
        if ($validator->fails()) {
            return redirect('/biuro/szablony/' . $key)->withErrors($validator, 'szablon')->withInput();
        }

        $subject = str_replace(["\r", "\n"], ' ', trim((string) $validator->validated()['temat']));
        $body = str_replace("\r\n", "\n", (string) $validator->validated()['tresc']);

        if ($request->input('akcja') === 'podglad') {
            return view('office::templates.edit', [
                'key' => $key,
                'label' => $templates->label($key),
                'subject' => $subject,
                'body' => $body,
                'overridden' => $templates->get($key)['overridden'],
                'preview' => self::preview($subject, $body),
                'unsaved' => true,
            ]);
        }

        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        $templates->save($key, $subject, $body, (int) $user->getKey());
        $auditLog->record($user, 'office.template_saved', null, ['szablon' => $key], $request->ip());

        return redirect('/biuro/szablony/' . $key)->with('biuro_status', OfficeText::get('szablony.zapisano'));
    }

    public function reset(Request $request, string $key, EmailTemplates $templates, AuditLog $auditLog): RedirectResponse
    {
        abort_unless(in_array($key, $templates->keys(), true), 404);
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        $templates->reset($key);
        $auditLog->record($user, 'office.template_reset', null, ['szablon' => $key], $request->ip());

        return redirect('/biuro/szablony/' . $key)->with('biuro_status', OfficeText::get('szablony.przywrocono'));
    }

    // Podgląd z przykładowymi wartościami znaczników, tak jak EmailTemplates::render.
    private static function preview(string $subject, string $body): RenderedEmail
    {
        $examples = (array) OfficeText::all()['szablony']['przyklady'];
        $replacements = [];
        foreach (EmailTemplates::PLACEHOLDERS as $placeholder) {
            $value = $placeholder === 'link' ? rtrim((string) config('app.url'), '/') . '/panel' : ($examples[$placeholder] ?? '');
            $replacements['{' . $placeholder . '}'] = (string) $value;
        }

        return new RenderedEmail(
            subject: str_replace(["\r", "\n"], ' ', strtr($subject, $replacements)),
            body: strtr($body, $replacements),
        );
    }
}
