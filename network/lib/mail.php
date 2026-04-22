<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
require_once $autoload;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

/**
 * Thin wrapper around PHPMailer configured for Resend SMTP (or any SMTP).
 */
final class Mailer
{
    public static function send(string $toEmail, string $toName, string $subject, string $htmlBody, ?string $textBody = null): bool
    {
        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = Config::require('SMTP_HOST');
            $mailer->Port = Config::int('SMTP_PORT', 465);
            $mailer->SMTPAuth = true;
            $mailer->Username = Config::require('SMTP_USERNAME');
            $mailer->Password = Config::require('SMTP_PASSWORD');
            $mailer->SMTPSecure = $mailer->Port === 465
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->CharSet = 'UTF-8';

            $mailer->setFrom(
                Config::require('SMTP_FROM_EMAIL'),
                Config::get('SMTP_FROM_NAME', 'Aana Network')
            );
            $mailer->addAddress($toEmail, $toName);
            $mailer->Subject = $subject;
            $mailer->isHTML(true);
            $mailer->Body = $htmlBody;
            $mailer->AltBody = $textBody ?? strip_tags($htmlBody);

            return $mailer->send();
        } catch (MailException $e) {
            error_log('Mailer error: ' . $e->getMessage());
            return false;
        }
    }

    public static function sendVerifyEmail(string $toEmail, string $toName, string $verifyUrl): bool
    {
        $html = self::layout('Welcome to Aana Network',
            "<p>Hi " . htmlspecialchars($toName) . ",</p>
             <p>Welcome! Please confirm your email to activate your Aana Network account.</p>
             <p style='margin:32px 0;'>
               <a href='" . htmlspecialchars($verifyUrl) . "'
                  style='background:#2563eb;color:#fff;padding:14px 28px;border-radius:50px;text-decoration:none;font-weight:600;'>
                 Confirm my email
               </a>
             </p>
             <p style='color:#6b7280;font-size:0.9rem;'>
               If the button doesn't work, copy and paste this link:<br>
               <a href='" . htmlspecialchars($verifyUrl) . "'>" . htmlspecialchars($verifyUrl) . "</a>
             </p>
             <p style='color:#6b7280;font-size:0.85rem;margin-top:28px;'>
               This link expires in 24 hours. If you didn't sign up, ignore this email.
             </p>"
        );
        return self::send($toEmail, $toName, 'Confirm your Aana Network account', $html);
    }

    public static function sendPasswordResetEmail(string $toEmail, string $toName, string $resetUrl): bool
    {
        $html = self::layout('Reset your password',
            "<p>Hi " . htmlspecialchars($toName) . ",</p>
             <p>We got a request to reset the password on your Aana Network account.</p>
             <p style='margin:32px 0;'>
               <a href='" . htmlspecialchars($resetUrl) . "'
                  style='background:#2563eb;color:#fff;padding:14px 28px;border-radius:50px;text-decoration:none;font-weight:600;'>
                 Reset password
               </a>
             </p>
             <p style='color:#6b7280;font-size:0.9rem;'>
               Link expires in 1 hour. If you didn't request this, ignore this email.
             </p>"
        );
        return self::send($toEmail, $toName, 'Reset your Aana Network password', $html);
    }

    private static function layout(string $heading, string $innerHtml): string
    {
        return "<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'></head>
<body style='margin:0;padding:0;background:#f8f9fa;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;'>
  <div style='max-width:560px;margin:40px auto;padding:40px 32px;background:#fff;border-radius:12px;color:#1a1a2e;line-height:1.6;'>
    <h1 style='font-size:1.5rem;font-weight:700;margin:0 0 16px;letter-spacing:-0.5px;'>{$heading}</h1>
    {$innerHtml}
    <hr style='border:none;border-top:1px solid #e5e7eb;margin:32px 0 20px;'>
    <p style='color:#6b7280;font-size:0.8rem;margin:0;'>Aana Network &middot; Operated by Aana Solutions</p>
  </div>
</body>
</html>";
    }
}
