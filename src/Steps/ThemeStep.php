<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Core\Theme\Theme;
use Digitalku\Core\Theme\ThemeManager;
use Illuminate\Validation\Rule;

/** Step 9: frontend theme from the themes shipped with the app. */
class ThemeStep extends Step
{
    public function key(): string
    {
        return 'theme';
    }

    public function view(): string
    {
        return 'installer::steps.theme';
    }

    /** @return array<string, Theme> */
    private function themes(): array
    {
        return app(ThemeManager::class)->available();
    }

    /** An app step before this one (desa_identitas.theme, shop_toko.theme…) may already have activated a theme: keep it. */
    private function defaultTheme(): ?string
    {
        $active = app(ThemeManager::class)->activeName();

        return $active !== null && isset($this->themes()[$active]) ? $active : array_key_first($this->themes());
    }

    public function fields(Context $context): array
    {
        $options = array_map(fn (Theme $t) => $t->title->resolve(), $this->themes());

        return [StepField::make('theme', 'select', __('installer::installer.fields.theme'))->options($options)->default($this->defaultTheme())];
    }

    public function viewData(Context $context): array
    {
        return ['themes' => $this->themes()];
    }

    public function rules(Context $context): array
    {
        return $this->themes() === [] ? [] : ['theme' => ['required', Rule::in(array_keys($this->themes()))]];
    }

    public function fromAnswers(array $answers): ?array
    {
        return ['theme' => $answers['theme'] ?? $this->defaultTheme()];
    }

    public function handle(array $input, Context $context): void
    {
        if (filled($input['theme'] ?? null)) {
            app(ThemeManager::class)->activate((string) $input['theme']);
        }
    }
}
