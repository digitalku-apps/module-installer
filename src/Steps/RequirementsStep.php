<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use Digitalku\Modules\Installer\Requirements;

/** Step 2: PHP, extensions, folders, limits. Red blocks, yellow warns. */
class RequirementsStep extends Step
{
    public function key(): string
    {
        return 'requirements';
    }

    public function view(): string
    {
        return 'installer::steps.requirements';
    }

    public function viewData(Context $context): array
    {
        return [
            'rows' => Requirements::check(),
            'appRoot' => Requirements::servedFromAppRoot(request()->getRequestUri()),
        ];
    }

    public function fromAnswers(array $answers): ?array
    {
        return [];
    }

    public function handle(array $input, Context $context): void
    {
        $rows = Requirements::check();
        if (! Requirements::passes($rows)) {
            $failed = array_map(fn ($r) => $r['label'], array_filter($rows, fn ($r) => $r['status'] === 'failed'));
            throw new StepFailed(__('installer::installer.requirements.failed', ['items' => implode(', ', $failed)]));
        }
    }
}
