<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Http\Controllers;

use Digitalku\Modules\Installer\Installer;
use Digitalku\Modules\Installer\InstallerRegistry;
use Digitalku\Modules\Installer\Runner;
use Digitalku\Modules\Installer\Steps\Context;
use Digitalku\Modules\Installer\Steps\MigrateStep;
use Digitalku\Modules\Installer\Steps\Step;
use Digitalku\Modules\Installer\Steps\StepFailed;
use Digitalku\Modules\Installer\Steps\TwoFactorStep;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class InstallerController
{
    public function __construct(private readonly InstallerRegistry $registry) {}

    public function index(): RedirectResponse
    {
        $current = $this->registry->current();

        return redirect()->route('dk.installer.step', $current?->key() ?? 'finish');
    }

    public function show(string $step): View|RedirectResponse
    {
        $definition = $this->registry->find($step) ?? abort(404);
        if (($redirect = $this->guardOrder($definition)) !== null) {
            return $redirect;
        }

        $context = new Context;

        if ($step === 'finish' && ! Installer::installed()) {
            (new Runner($context))->run($definition, []);
            session()->put('dk-installer.finished', true);
        }

        return view($definition->view(), [
            'step' => $definition,
            'steps' => $this->registry->steps(),
            'context' => $context,
            'fields' => $definition->fields($context),
            'values' => session()->getOldInput() + Installer::answers($step) + $this->defaults($definition, $context),
            'completed' => Installer::isCompleted($step),
        ] + $definition->viewData($context));
    }

    public function store(Request $request, string $step): RedirectResponse
    {
        $definition = $this->registry->find($step) ?? abort(404);
        if (($redirect = $this->guardOrder($definition)) !== null) {
            return $redirect;
        }
        $context = new Context;

        if ($step === 'language' && $request->boolean('preview')) {
            session()->put('dk-installer.locale', (string) $request->input('locale'));

            return back()->withInput($request->only('locale'));
        }

        if ($request->boolean('skip') && $definition->optional()) {
            Installer::complete($step, ['skipped' => true]);

            return $this->index();
        }

        if ($definition instanceof TwoFactorStep && $request->input('action') === 'send_email') {
            $sent = $definition->sendEmailCode();

            return back()->withInput()->with('dk-installer.notice', __($sent ? 'installer::installer.two_factor.email_sent' : 'installer::installer.two_factor.email_wait'));
        }

        try {
            $messages = (new Runner($context))->submit($definition, $request->all() + $request->allFiles());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('dk.installer.step', $step));
        } catch (StepFailed $e) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->with('dk-installer.error', $e->getMessage());
        }

        if ($step === 'language') {
            session()->put('dk-installer.locale', (string) $request->input('locale'));
        }

        $redirect = $definition instanceof TwoFactorStep
            ? redirect()->route('dk.installer.step', $step) // show the recovery codes first
            : $this->index();

        return $messages === [] ? $redirect : $redirect->with('dk-installer.notice', implode(' ', $messages));
    }

    /** One chunk of migrations (AJAX). */
    public function migrate(): JsonResponse
    {
        if (! Installer::isCompleted('database')) {
            return response()->json(['message' => __('installer::installer.errors.order')], 409);
        }

        try {
            return response()->json(MigrateStep::chunk((int) config('dk-installer.migrations_per_request', 8)) + ['next' => route('dk.installer.index')]);
        } catch (StepFailed $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /** "Start over": forget progress and empty the application tables (spec 07 §5). */
    public function restart(Request $request): RedirectResponse
    {
        if (Installer::isCompleted('database')) {
            try {
                Schema::dropAllTables();
            } catch (Throwable $e) {
                Installer::log('Restart: could not drop tables: '.$e->getMessage());
            }
            DB::purge();
        }

        Installer::resetState();
        session()->forget(['dk-installer.recovery_codes', 'dk-installer.totp_secret', 'dk-installer.demo_accounts']);

        return redirect()->route('dk.installer.step', 'language');
    }

    public function token(): View
    {
        return view('installer::token');
    }

    public function checkToken(Request $request): RedirectResponse
    {
        $given = (string) $request->input('token');
        if (! hash_equals((string) config('dk-installer.token'), $given)) {
            return back()->withErrors(['token' => __('installer::installer.token.invalid')]);
        }
        session()->put('dk-installer.token', $given);

        return redirect()->route('dk.installer.index');
    }

    /** Earlier required steps must be done first. */
    private function guardOrder(Step $definition): ?RedirectResponse
    {
        if (Installer::installed()) {
            return null; // only the finish page gets here (InstallerGate)
        }

        foreach ($this->registry->steps() as $key => $step) {
            if ($key === $definition->key()) {
                return null;
            }
            if (! Installer::isCompleted($key)) {
                return redirect()->route('dk.installer.step', $key);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function defaults(Step $step, Context $context): array
    {
        $values = [];
        foreach ($step->fields($context) as $field) {
            $values[$field->name] = $field->default;
        }

        return $values;
    }
}
