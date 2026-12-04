<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Auth\PasswordRules;
use Digitalku\Core\Auth\Users;
use Digitalku\Modules\Installer\Installer;
use Illuminate\Database\Eloquent\Model;

/** Step 6: the first Super Admin. Re-running updates the same account. */
class AdminStep extends Step
{
    public function key(): string
    {
        return 'admin';
    }

    public function fields(Context $context): array
    {
        $t = fn (string $k) => __('installer::installer.fields.'.$k);

        return [
            StepField::make('name', 'text', $t('name')),
            StepField::make('username', 'text', $t('username'))->help($t('username_help')),
            StepField::make('email', 'email', $t('email')),
            StepField::make('password', 'password', $t('password'))->secret(),
            StepField::make('password_confirmation', 'password', $t('password_confirmation'))->secret()->webOnly(),
        ];
    }

    public function rules(Context $context): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', PasswordRules::make(), ...($context->isWeb() ? ['confirmed'] : [])],
        ];
    }

    public function handle(array $input, Context $context): void
    {
        $model = Users::model();
        $existing = Installer::data('admin_id');
        $user = ($existing !== null ? $model::query()->find($existing) : null) ?? new $model;

        $clash = $model::query()->where('username', mb_strtolower((string) $input['username']))->when($user->exists, fn ($q) => $q->whereKeyNot($user->getKey()))->exists();
        if ($clash) {
            throw new StepFailed(__('validation.unique', ['attribute' => __('installer::installer.fields.username')]));
        }

        $user->forceFill([
            'name' => $input['name'],
            'username' => mb_strtolower((string) $input['username']),
            'email' => $input['email'],
            'password' => $input['password'],
            'is_active' => true,
        ])->save();

        app(PermissionRegistry::class)->sync();
        if (method_exists($user, 'syncRoles')) {
            $user->syncRoles([PermissionRegistry::SUPER_ADMIN]);
        }

        Installer::remember('admin_id', $user->getKey());
    }

    public static function admin(): ?Model
    {
        $id = Installer::data('admin_id');

        return $id === null ? null : Users::model()::query()->find($id);
    }
}
