<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Console;

use Digitalku\Core\System\About;
use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\InstallerRegistry;
use Digitalku\Modules\Installer\Requirements;
use Digitalku\Modules\Installer\Runner;
use Digitalku\Modules\Installer\Steps\Context;
use Digitalku\Modules\Installer\Steps\FinishStep;
use Digitalku\Modules\Installer\Steps\Step;
use Digitalku\Modules\Installer\Steps\StepFailed;
use Digitalku\Modules\Installer\Steps\StepField;
use Digitalku\Modules\Installer\Steps\TwoFactorStep;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\search;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;
use function Laravel\Prompts\textarea;

/**
 * php artisan dk:install                         interactive, resumes where it stopped
 * php artisan dk:install --answers=install.json  non-interactive, JSON output (spec 07 §8)
 * php artisan dk:install --answers=- < x.json    same, answers read from stdin (secrets never touch disk/argv)
 * php artisan dk:install --force                 reinstall (confirm by typing the institution name)
 */
class InstallCommand extends Command
{
    protected $signature = 'dk:install
        {--answers= : Path to install.json, or - to read it from stdin (non-interactive)}
        {--force : Reinstall: deletes all application data}
        {--confirm-name= : Institution name, to confirm --force without a prompt}';

    protected $description = 'Install the application';

    public function handle(InstallerRegistry $registry): int
    {
        $answersFile = $this->option('answers');
        $json = is_string($answersFile) && $answersFile !== '';

        if (Installer::installed()) {
            if (! $this->option('force')) {
                return $this->fail_(__('installer::installer.cli.already_installed'), $json);
            }
            if (! $this->confirmReinstall()) {
                return $this->fail_(__('installer::installer.cli.reinstall_cancelled'), $json);
            }
            $this->wipe();
        }

        return $json ? $this->fromAnswers($registry, (string) $answersFile) : $this->interactive($registry);
    }

    private function interactive(InstallerRegistry $registry): int
    {
        $context = new Context(Context::CLI);
        $runner = new Runner($context);

        foreach ($registry->steps() as $key => $step) {
            if (Installer::isCompleted($key)) {
                continue;
            }
            $this->newLine();
            $this->components->info($step->label());
            if ($step->description()) {
                $this->line('  '.$step->description());
            }

            if ($key === 'requirements') {
                $this->requirementsTable();
            }
            if ($step instanceof TwoFactorStep) {
                $this->line('  '.__('installer::installer.cli.totp_hint'));
                $this->line('  '.$step->otpauthUrl($context));
                $this->line('  '.__('installer::installer.two_factor.secret').': <options=bold>'.$step->secret($context).'</>');
            }

            while (true) {
                if ($step->optional() && ! confirm(__('installer::installer.cli.do_optional', ['step' => $step->label()]), default: false)) {
                    Installer::complete($key, ['skipped' => true]);
                    break;
                }

                try {
                    $input = $this->ask_($step, $context);
                    if ($step instanceof FinishStep) {
                        $runner->run($step, $input);
                    } else {
                        $runner->submit($step, $input);
                    }
                    foreach ($context->pullMessages() as $message) {
                        $this->components->twoColumnDetail($message, '<fg=green>OK</>');
                    }
                    break;
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $messages) {
                        $this->components->error(implode(' ', $messages));
                    }
                } catch (StepFailed $e) {
                    $this->components->error($e->getMessage());
                    if (! confirm(__('installer::installer.cli.retry'), default: true)) {
                        return self::FAILURE;
                    }
                }
            }

            if ($step instanceof TwoFactorStep && is_array($codes = $context->get('recovery_codes'))) {
                $this->components->warn(__('installer::installer.two_factor.codes_intro'));
                $this->line('  '.implode('  ', $codes));
            }
        }

        $this->summary($context);

        return self::SUCCESS;
    }

    private function fromAnswers(InstallerRegistry $registry, string $file): int
    {
        $answers = json_decode($this->readAnswers($file) ?? '', true);
        if (! is_array($answers)) {
            return $this->fail_(__('installer::installer.cli.answers_invalid', ['file' => $file === '-' ? 'stdin' : $file]), true);
        }

        $context = new Context(Context::ANSWERS);
        $runner = new Runner($context);
        $report = [];

        foreach ($registry->steps() as $key => $step) {
            if (Installer::isCompleted($key)) {
                $report[] = ['step' => $key, 'status' => 'done'];

                continue;
            }
            if ($step->interactive()) {
                $report[] = ['step' => $key, 'status' => 'skipped', 'message' => __('installer::installer.cli.interactive_skipped')];
                Installer::complete($key, ['skipped' => true]);

                continue;
            }
            $input = $step->fromAnswers($answers);
            if ($input === null) {
                if (! $step->optional()) {
                    return $this->report($report, ['step' => $key, 'status' => 'failed', 'message' => __('installer::installer.cli.answers_missing', ['key' => $key])]);
                }
                Installer::complete($key, ['skipped' => true]);
                $report[] = ['step' => $key, 'status' => 'skipped'];

                continue;
            }

            try {
                $step instanceof FinishStep ? $runner->run($step, $input) : $runner->submit($step, $input);
                $messages = $context->pullMessages();
                $report[] = ['step' => $key, 'status' => 'ok'] + ($messages !== [] ? ['message' => implode(' ', $messages)] : []);
            } catch (ValidationException $e) {
                return $this->report($report, ['step' => $key, 'status' => 'failed', 'message' => collect($e->errors())->flatten()->implode(' '), 'errors' => $e->errors()]);
            } catch (StepFailed $e) {
                return $this->report($report, ['step' => $key, 'status' => 'failed', 'message' => $e->getMessage()]);
            }
        }

        return $this->report($report, null, $context->get('demo_accounts', []));
    }

    /** "-" reads stdin: the stream set on the input (tests, embedding), otherwise the process stdin. */
    private function readAnswers(string $file): ?string
    {
        if ($file !== '-') {
            return is_file($file) ? (string) file_get_contents($file) : null;
        }

        $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;
        $contents = stream_get_contents($stream ?? STDIN);

        return $contents === false ? null : $contents;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>|null  $failure
     * @param  mixed  $demo
     */
    private function report(array $steps, ?array $failure, $demo = []): int
    {
        if ($failure !== null) {
            $steps[] = $failure;
        }
        $this->line((string) json_encode([
            'status' => $failure === null ? 'ok' : 'failed',
            'steps' => $steps,
            'demo_accounts' => $demo,
            'cron' => FinishStep::cronLine(),
            'version' => $failure === null ? About::app()['version'] : null,
            'login_url' => $failure === null ? $this->siteUrl('dk.login') : null,
            'admin_url' => $failure === null ? $this->siteUrl('dk.admin.dashboard') : null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $failure === null ? self::SUCCESS : self::FAILURE;
    }

    /** Built on APP_URL from the answers (https stays https), not on the CLI request which has no real host. */
    private function siteUrl(string $route): string
    {
        return rtrim((string) config('app.url'), '/').route($route, [], false);
    }

    /** @return array<string, mixed> */
    private function ask_(Step $step, Context $context): array
    {
        $input = [];
        foreach ($step->fields($context) as $field) {
            if ($field->webOnly || $field->type === 'file' || ! $field->isVisible($input) || ($field->type === 'select' && $field->options === [])) {
                continue;
            }
            $input[$field->name] = $this->prompt($field);
        }

        return $input;
    }

    private function prompt(StepField $field): mixed
    {
        $default = $field->default;

        return match ($field->type) {
            'password' => password($field->label, hint: (string) $field->help),
            'toggle' => confirm($field->label, default: (bool) $default, hint: (string) $field->help),
            'textarea' => textarea($field->label, default: (string) $default),
            'select' => count($field->options) > 15
                ? search($field->label, fn (string $q) => array_filter($field->options, fn ($l, $v) => $q === '' || stripos($v.' '.$l, $q) !== false, ARRAY_FILTER_USE_BOTH), placeholder: (string) $default)
                : select($field->label, $field->options, default: $default === null ? null : (string) $default),
            default => text($field->label, default: (string) ($default ?? ''), hint: (string) $field->help),
        };
    }

    private function requirementsTable(): void
    {
        $colors = ['ok' => 'green', 'warning' => 'yellow', 'failed' => 'red'];
        foreach (Requirements::check() as $row) {
            if ($row['status'] !== 'ok') {
                $this->components->twoColumnDetail($row['label'], "<fg={$colors[$row['status']]}>{$row['value']}</>");
            }
        }
    }

    private function summary(Context $context): void
    {
        $this->newLine();
        $this->components->info(__('installer::installer.finish.title'));
        $this->line('  '.__('installer::installer.finish.cron'));
        $this->line('  <options=bold>'.FinishStep::cronLine().'</>');
        foreach ((array) $context->get('demo_accounts', []) as $account) {
            $this->components->twoColumnDetail($account['role'].' · '.$account['username'], $account['password']);
        }
        $this->line('  '.__('installer::installer.finish.login').': '.route('dk.login'));
    }

    private function confirmReinstall(): bool
    {
        $name = (string) setting('general.identity.name');
        $given = $this->option('confirm-name');
        if (! is_string($given) || $given === '') {
            if (! $this->input->isInteractive()) {
                return false;
            }
            $this->components->warn(__('installer::installer.cli.reinstall_warning'));
            $given = text(__('installer::installer.cli.type_name', ['name' => $name]));
        }

        return hash_equals($name, $given);
    }

    private function wipe(): void
    {
        try {
            Schema::dropAllTables();
        } catch (Throwable $e) {
            Installer::log('Reinstall: could not drop tables: '.$e->getMessage());
        }
        @unlink(Installer::lockPath());
        Installer::resetState();
        config(['dk-installer.assume_installed' => false]);
    }

    private function fail_(string $message, bool $json): int
    {
        if ($json) {
            $this->line((string) json_encode(['status' => 'failed', 'message' => $message], JSON_UNESCAPED_UNICODE));
        } else {
            $this->components->error($message);
        }

        return self::FAILURE;
    }
}
