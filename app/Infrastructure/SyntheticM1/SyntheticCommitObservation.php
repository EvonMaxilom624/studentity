<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\BSON\Binary;
use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;
use MongoDB\Driver\Session;

/** Per-session, memory-only observation of failures hidden by driver commit retries. */
final class SyntheticCommitObservation implements CommandSubscriber
{
    public bool $failed = false;

    private array $requests = [];

    private string $sessionId;

    public function __construct(Session $session)
    {
        $logical = (array) $session->getLogicalSessionId();
        $this->sessionId = $logical['id']->getData();
    }

    public function commandStarted(CommandStartedEvent $event): void
    {
        if ($event->getCommandName() !== 'commitTransaction') {
            return;
        }
        $logical = (array) ($event->getCommand()->lsid ?? []);
        $id = $logical['id'] ?? null;
        if ($id instanceof Binary && hash_equals($this->sessionId, $id->getData())) {
            $this->requests[$event->getRequestId()] = true;
        }
    }

    public function commandFailed(CommandFailedEvent $event): void
    {
        if (isset($this->requests[$event->getRequestId()])) {
            $this->failed = true;
            unset($this->requests[$event->getRequestId()]);
        }
    }

    public function commandSucceeded(CommandSucceededEvent $event): void
    {
        unset($this->requests[$event->getRequestId()]);
    }
}
