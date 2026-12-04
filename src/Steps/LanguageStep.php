<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Core\Attribution\Attribution;
use Digitalku\Core\Localization\Locales;
use Digitalku\Modules\Installer\Installer;
use Illuminate\Validation\Rule;

/** Step 1: installer language (= default app language) + license agreement (spec 10 §5). */
class LanguageStep extends Step
{
    public function key(): string
    {
        return 'language';
    }

    public function view(): string
    {
        return 'installer::steps.language';
    }

    public function fields(Context $context): array
    {
        return [
            StepField::make('locale', 'select', __('installer::installer.fields.locale'))
                ->options(Locales::options())->default(app()->getLocale()),
            StepField::make('accept_license', 'toggle', __('dk::attribution.notice.accept'))
                ->help(__('dk::attribution.notice.consequence', ['days' => Attribution::GRACE_DAYS])),
        ];
    }

    public function rules(Context $context): array
    {
        return [
            'locale' => ['required', Rule::in(array_keys(Locales::options()))],
            'accept_license' => ['accepted'],
        ];
    }

    public function fromAnswers(array $answers): ?array
    {
        return ['locale' => $answers['locale'] ?? 'id', 'accept_license' => $answers['accept_license'] ?? false];
    }

    public function handle(array $input, Context $context): void
    {
        Installer::remember('locale', (string) $input['locale']);
        app()->setLocale((string) $input['locale']);
    }
}
