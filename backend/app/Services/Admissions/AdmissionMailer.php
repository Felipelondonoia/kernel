<?php

namespace App\Services\Admissions;

use App\Mail\AdmissionMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envía los correos de admisión sin detener el proceso: si el servidor de correo falla, se registra
 * y la pantalla ofrece copiar el enlace para enviarlo por otro medio.
 */
class AdmissionMailer
{
    public function send(string $to, AdmissionMail $mail): bool
    {
        try {
            Mail::to($to)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Correo de admisiones no enviado', ['error' => $e->getMessage(), 'subject' => $mail->title]);

            return false;
        }
    }

    public static function frontendUrl(string $path): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/'.ltrim($path, '/');
    }
}
