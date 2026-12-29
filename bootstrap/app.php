<?php

use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Presentation\Support\PanelText;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only private addresses (the Docker network tunnel/proxy) may set the scheme.
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '172.16.0.0/12', '192.168.0.0/16'], headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        // Bez sesji: Biuro wraca na swój ekran logowania, reszta na ekran logowania Panelu Partnera.
        $middleware->redirectGuestsTo(static fn (Request $request): string => $request->is('biuro', 'biuro/*') ? '/biuro' : '/panel');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Formularz Panelu albo Biura wysłany po wygaśnięciu sesji (419): ekran logowania z komunikatem zamiast strony błędu.
        $exceptions->render(static function (HttpExceptionInterface $e, Request $request) {
            // Zaproszona osoba nie ma jeszcze hasła, więc wraca na swój link, a nie na logowanie.
            if ($e->getStatusCode() === 419 && $request->is('panel/zaproszenie/*')) {
                return redirect('/' . $request->path() . '?' . $request->server->get('QUERY_STRING', ''))->with('panel_error', PanelText::get('zaproszenie.sesja'));
            }
            if ($e->getStatusCode() === 419 && $request->is('panel', 'panel/*') && ! $request->expectsJson()) {
                return redirect('/panel')->with('panel_error', PanelText::get('bledy.sesja'));
            }
            if ($e->getStatusCode() === 419 && $request->is('biuro', 'biuro/*') && ! $request->expectsJson()) {
                return redirect('/biuro')->with('biuro_error', OfficeText::get('bledy.sesja'));
            }

            return null;
        });
    })->create();
