<?php

namespace App\Infrastructure\Development;

use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** Local solo-testing authorization only. No OTPs, account mutation or arbitrary recipients. */
final class DevelopmentMailCheck extends Command
{
    public const RECIPIENT = 'projectstudentity@gmail.com';

    public const SUBJECT = 'Studentity - restricted email delivery check';

    public const BODY = 'This is a developer-requested Studentity email delivery check. It contains no student records, verification codes or credentials. It grants no university authority.';

    protected $signature = 'development:mail-check {--send : Send one fixed check via HTTPS after explicit local opt-in}';

    protected $description = 'Inspect mail locally, or test HTTPS delivery to the sole authorized reviewer';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || config('development.enabled') !== true) {
            $this->error('Local development access is required. Hosted delivery is not authorized by the local testing document.');

            return self::FAILURE;
        }
        $send = $this->option('send');
        $sender = config('mail.from.address');
        if ($send && (config('development.mail_external_enabled') !== true ||
            ! is_string(config('services.resend.key')) || trim(config('services.resend.key')) === '' ||
            config('mail.mailers.development_resend.transport') !== 'development_resend' ||
            ! is_string($sender) || ! filter_var($sender, FILTER_VALIDATE_EMAIL) ||
            in_array(strtolower(substr(strrchr($sender, '@'), 1)), ['example.com', 'example.org', 'example.net'], true) ||
            preg_match('/\.(test|invalid|localhost)$/i', $sender))) {
            $this->error('External delivery is disabled or incomplete. Configure the Resend key, provider-authorized sender and local opt-in.');

            return self::FAILURE;
        }
        try {
            $result = Mail::mailer($send ? 'development_resend' : 'array')->raw(self::BODY,
                fn (Message $message) => $message->to(self::RECIPIENT)->subject(self::SUBJECT));
            if ($result === null) {
                $this->error('Mail was not accepted for sending.');

                return self::FAILURE;
            }
        } catch (\Throwable) {
            // Provider exceptions may contain request headers, recipients or response bodies.
            $this->error('Email check failed. No delivery claim; check provider settings privately. No automatic retry.');

            return self::FAILURE;
        }
        if ($send) {
            $this->info('Provider accepted the check. Inbox receipt is not yet verified; confirm it in the authorized mailbox.');
        } else {
            $this->info('Local inspection only. No external delivery.');
            $this->line(self::SUBJECT);
            $this->line(self::BODY);
        }

        return self::SUCCESS;
    }
}
