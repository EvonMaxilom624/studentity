<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\SyntheticM1\EncryptedSessionLabStore;

require_once __DIR__.'/SessionFenceRejected.php';

// Historical test name shares the reviewed implementation.
class_alias(EncryptedSessionLabStore::class, __NAMESPACE__.'\\EncryptedSessionLabStore');
