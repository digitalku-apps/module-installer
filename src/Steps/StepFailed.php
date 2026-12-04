<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Steps;

use RuntimeException;

/** A readable error shown to the person installing (details go to install.log). */
final class StepFailed extends RuntimeException {}
