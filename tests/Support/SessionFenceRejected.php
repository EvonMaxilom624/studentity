<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\SyntheticM1\SessionFenceRejected;

// Historical test name shares the reviewed implementation.
class_alias(SessionFenceRejected::class, __NAMESPACE__.'\\SessionFenceRejected');
