<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Core\Notifications\MailTester;
use Digitalku\Modules\Installer\Installer;

/** Step 5 (optional): SMTP + test message. Filled in → email 2FA usable right away. */
class MailStep extends Step
{
    public function key(): string
    {
        return 'mail';
    }

    public function optional(): bool
    {
        return true;
    }

    public function fields(Context $context): array
    {
        $t = fn (string $k) => __('installer::installer.fields.'.$k);

        return [
            StepField::make('host', 'text', $t('smtp_host')),
            StepField::make('port', 'number', $t('port'))->default(587),
            StepField::make('encryption', 'select', $t('encryption'))->options(['tls' => 'TLS', 'ssl' => 'SSL', 'none' => $t('none')])->default('tls'),
            StepField::make('username', 'text', $t('username')),
            StepField::make('password', 'password', $t('password'))->secret(),
            StepField::make('from_address', 'email', $t('from_address')),
            StepField::make('from_name', 'text', $t('from_name')),
            StepField::make('test_to', 'email', $t('test_to'))->help($t('test_to_help')),
        ];
    }

    public function rules(Context $context): array
    {
        return [
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', 'in:tls,ssl,none'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required', 'email'],
            'from_name' => ['nullable', 'string', 'max:150'],
            'test_to' => ['nullable', 'email'],
        ];
    }

    public function handle(array $input, Context $context): void
    {
        settings()->setMany([
            'email.smtp.host' => $input['host'],
            'email.smtp.port' => (int) $input['port'],
            'email.smtp.encryption' => $input['encryption'],
            'email.smtp.username' => $input['username'] ?? null,
            'email.smtp.password' => $input['password'] ?? null,
            'email.sender.from_address' => $input['from_address'],
            'email.sender.from_name' => $input['from_name'] ?? null,
        ]);

        if (filled($input['test_to'] ?? null)) {
            $error = MailTester::send((string) $input['test_to']);
            if ($error !== null) {
                Installer::log('Test email failed: '.$error);
                throw new StepFailed(__('dk::notifications.test_mail.failed', ['error' => $error]));
            }
            $context->say(__('dk::notifications.test_mail.sent', ['email' => $input['test_to']]));
        }

        Installer::remember('mail', true);
    }
}
