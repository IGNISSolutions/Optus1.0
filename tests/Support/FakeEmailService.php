<?php

namespace App\Services;

/**
 * Reemplazo de App\Services\EmailService para los tests.
 *
 * tests/bootstrap.php declara esta clase ANTES de cargar el autoloader de
 * composer, así que cualquier `new EmailService()` del código de la app usa
 * esta versión: no abre SMTP y registra cada envío para poder verificar a
 * quién se le habría mandado el mail.
 */
class EmailService
{
    /** @var array<int, array{subject: string, to: string[], alias: mixed}> */
    public static $sent = [];

    /** @var string[] direcciones para las que el envío falla (simula un error SMTP) */
    public static $failFor = [];

    public static function reset()
    {
        self::$sent = [];
        self::$failFor = [];
    }

    /** @return string[] todas las direcciones a las que se intentó mandar algo */
    public static function allRecipients()
    {
        $all = [];
        foreach (self::$sent as $mail) {
            foreach ($mail['to'] as $to) {
                $all[] = $to;
            }
        }
        return $all;
    }

    public function send($message, $subject, $email_to, $alias, $withCC = false)
    {
        $to = [];
        foreach ((is_iterable($email_to) ? $email_to : [$email_to]) as $email) {
            $to[] = $email;
        }

        if (empty(array_filter($to))) {
            // Igual que PHPMailer real: sin destinatarios el envío falla.
            return ['success' => false, 'message' => 'You must provide at least one recipient email address.'];
        }

        if (array_intersect($to, self::$failFor)) {
            return ['success' => false, 'message' => 'SMTP Error: simulado en tests.'];
        }

        self::$sent[] = ['subject' => $subject, 'to' => $to, 'alias' => $alias];

        return ['success' => true, 'message' => 'Mensaje enviado con éxito.'];
    }

    public function sendBcc($message, $subject, $email_to, $alias, $withCC = false, $chunkSize = 80)
    {
        return $this->send($message, $subject, $email_to, $alias, $withCC);
    }

    public function sendMultiple($emails)
    {
        $results = [];
        foreach ($emails as $emailData) {
            $results[] = $this->send(
                $emailData['message'],
                $emailData['subject'],
                $emailData['email_to'],
                $emailData['alias'],
                isset($emailData['withCC']) ? $emailData['withCC'] : false
            );
        }
        return $results;
    }
}
