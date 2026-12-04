<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Step 8: institution name, address, logo, primary colour, time zone. */
class IdentityStep extends Step
{
    public function key(): string
    {
        return 'identity';
    }

    public function fields(Context $context): array
    {
        $t = fn (string $k) => __('installer::installer.fields.'.$k);
        $zones = DateTimeZone::listIdentifiers();

        return [
            StepField::make('name', 'text', $t('institution')),
            StepField::make('address', 'textarea', $t('address')),
            StepField::make('logo', 'file', $t('logo'))->help($t('logo_help'))->webOnly(),
            StepField::make('primary_color', 'color', $t('primary_color'))->default('#1677ff'),
            StepField::make('timezone', 'select', $t('timezone'))->options(array_combine($zones, $zones))->default('Asia/Jakarta'),
        ];
    }

    public function rules(Context $context): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:1024'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'timezone' => ['required', 'timezone'],
        ];
    }

    public function handle(array $input, Context $context): void
    {
        settings()->setMany([
            'general.identity.name' => $input['name'],
            'general.identity.address' => $input['address'] ?? null,
            'branding.colors.primary' => strtolower((string) $input['primary_color']),
            'general.regional.timezone' => $input['timezone'],
        ]);

        if (($logo = $input['logo'] ?? null) instanceof UploadedFile) {
            $path = $logo->store('settings', 'public');
            if (is_string($path)) {
                settings()->set('branding.logos.logo_light', Storage::disk('public')->url($path));
            }
        }
    }
}
