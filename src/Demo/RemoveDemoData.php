<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Demo;

use Digitalku\Core\Settings\CardAction;
use RuntimeException;

/** Settings → System → Demo data → "Remove demo data". */
final class RemoveDemoData implements CardAction
{
    public function __invoke(array $values): string
    {
        $demo = app(Demo::class);
        if (! $demo->active()) {
            throw new RuntimeException(__('installer::installer.demo.none'));
        }

        return __('installer::installer.demo.removed', ['count' => $demo->remove()]);
    }
}
