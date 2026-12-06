<?php

declare(strict_types=1);

namespace App\Notify;

use InvalidArgumentException;

/** The kinds of notifications modules registered (a module registers its own when it boots). */
final class NotificationTypes
{
    /** @var array<string, NotificationType> */
    private array $types = [];

    public function register(NotificationType $type): void
    {
        if (isset($this->types[$type->key])) {
            throw new InvalidArgumentException("Notification type [$type->key] is already registered.");
        }

        $this->types[$type->key] = $type;
    }

    public function get(string $key): NotificationType
    {
        return $this->types[$key] ?? throw new InvalidArgumentException("Unknown notification type [$key].");
    }

    public function has(string $key): bool
    {
        return isset($this->types[$key]);
    }

    /**
     * @return list<NotificationType>
     */
    public function all(): array
    {
        return array_values($this->types);
    }
}
