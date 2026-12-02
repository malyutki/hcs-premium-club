<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\Programme\Application\CommissionInvoices;
use App\Modules\Programme\Domain\CommissionInvoice;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Faktura prowizyjna w Panelu (plik 02, rozdział 7): wgranie PDF za zamknięty miesiąc i pobranie własnej faktury.
final class InvoiceController
{
    public function store(Request $request, CommissionInvoices $invoices, string $month): RedirectResponse
    {
        $partner = self::partner($request);
        $back = '/panel/zamowienia?miesiac=' . $month . '#faktura';
        $validator = Validator::make($request->only('faktura'), [
            'faktura' => ['required', 'file', 'mimes:pdf', 'max:' . CommissionInvoices::MAX_KILOBYTES, self::pdfRule()],
        ], [
            'required' => PanelText::get('faktura.blad_plik'),
            'file' => PanelText::get('faktura.blad_plik'),
            'mimes' => PanelText::get('faktura.blad_plik'),
            'max' => PanelText::get('faktura.blad_rozmiar'),
        ]);
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator, 'faktura');
        }
        $file = $request->file('faktura');
        assert($file instanceof UploadedFile);
        try {
            $invoices->upload($partner, $month, (string) $file->getRealPath(), $file->getClientOriginalName(), $request->ip());
        } catch (InvalidArgumentException $exception) {
            return redirect($back)->withErrors(['faktura' => $exception->getMessage()], 'faktura');
        }

        return redirect($back)->with('panel_status', PanelText::get('faktura.wgrana'));
    }

    public function download(Request $request, string $month): StreamedResponse
    {
        $invoice = CommissionInvoices::of(self::partner($request), $month);
        abort_if($invoice === null, 404);

        return Storage::disk(CommissionInvoice::DISK)->download($invoice->path, $invoice->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function partner(Request $request): Partner
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        return $partner;
    }

    private static function pdfRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile || ! \App\Modules\Office\Application\ProgramDocuments::isPdf((string) $value->getRealPath())) {
                $fail(PanelText::get('faktura.blad_plik'));
            }
        };
    }
}
