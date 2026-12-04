<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Core\Auth\TwoFactor\EmailOtp;
use Digitalku\Core\Auth\TwoFactor\RecoveryCodes;
use Digitalku\Core\Auth\TwoFactor\Totp;
use Digitalku\Modules\Installer\Installer;
use Illuminate\Database\Eloquent\Model;

/**
 * Step 7: 2FA for the Super Admin (optional, recommended). TOTP, or email OTP when SMTP was set up.
 * Skipped with --answers or the "Skip" button: it can be turned on later from the profile.
 */
class TwoFactorStep extends Step
{
    public function key(): string
    {
        return 'two_factor';
    }

    public function interactive(): bool
    {
        return true;
    }

    public function optional(): bool
    {
        return true;
    }

    public function view(): string
    {
        return 'installer::steps.two-factor';
    }

    public function fields(Context $context): array
    {
        $methods = ['totp' => __('installer::installer.two_factor.totp')];
        if ($this->emailAvailable()) {
            $methods['email'] = __('installer::installer.two_factor.email');
        }

        return [
            StepField::make('method', 'select', __('installer::installer.two_factor.method'))->options($methods)->default('totp'),
            StepField::make('code', 'text', __('installer::installer.two_factor.code')),
        ];
    }

    public function rules(Context $context): array
    {
        return [
            'method' => ['required', $this->emailAvailable() ? 'in:totp,email' : 'in:totp'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    public function viewData(Context $context): array
    {
        $user = $this->admin();
        $secret = $this->secret($context);

        return [
            'secret' => $secret,
            'qr' => app(Totp::class)->qrSvg($this->issuer(), (string) $user->getAttribute('username'), $secret),
            'emailAvailable' => $this->emailAvailable(),
            'email' => (string) $user->getAttribute('email'),
            'recoveryCodes' => $context->get('recovery_codes'),
        ];
    }

    /** Web: "send me a code" for the email method. */
    public function sendEmailCode(): bool
    {
        return $this->emailAvailable() && app(EmailOtp::class)->send($this->admin());
    }

    public function secret(Context $context): string
    {
        $secret = $context->get('totp_secret');
        if (! is_string($secret) || $secret === '') {
            $secret = app(Totp::class)->generateSecret();
            $context->put('totp_secret', $secret);
        }

        return $secret;
    }

    public function otpauthUrl(Context $context): string
    {
        return app(Totp::class)->otpauthUrl($this->issuer(), (string) $this->admin()->getAttribute('username'), $this->secret($context));
    }

    public function handle(array $input, Context $context): void
    {
        $user = $this->admin();
        $code = preg_replace('/\s+/', '', (string) $input['code']) ?? '';

        if ($input['method'] === 'email') {
            if (! app(EmailOtp::class)->verify($user, $code)) {
                throw new StepFailed(__('installer::installer.two_factor.invalid'));
            }
            $secret = null;
        } else {
            $secret = $this->secret($context);
            if (! app(Totp::class)->verify($secret, $code)) {
                throw new StepFailed(__('installer::installer.two_factor.invalid'));
            }
        }

        $codes = app(RecoveryCodes::class)->generate();
        if (method_exists($user, 'enableTwoFactor')) {
            $user->enableTwoFactor((string) $input['method'], $codes, $secret);
        }
        $context->forget('totp_secret');
        $context->put('recovery_codes', $codes);
    }

    private function admin(): Model
    {
        return AdminStep::admin() ?? throw new StepFailed(__('installer::installer.errors.no_admin'));
    }

    private function emailAvailable(): bool
    {
        return (bool) Installer::data('mail', false);
    }

    private function issuer(): string
    {
        return (string) (Installer::answers('identity')['name'] ?? setting('general.identity.name', config('app.name')));
    }
}
