<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * A demo account was created for $role. Apps can link it to their demo data
 * (e.g. the demo lecturer record) or give it a data scope.
 */
final readonly class DemoAccountCreated
{
    public function __construct(public Model $user, public string $role) {}
}
