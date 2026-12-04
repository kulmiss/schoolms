<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Models\User;

/**
 * One box on the home dashboard, made by a module. It decides itself who may see it (rights, own classes)
 * and returns null when the person should not see it or there is nothing to show.
 *
 * Shapes (texts are translation keys; names of classes, subjects and people are data):
 *  - stats: ['kind' => 'stats', 'title' => key, 'items' => [['label' => key, 'value' => int|float|null, 'unit' => 'count'|'money'|'percent', 'tone'?, 'link'?]]]
 *  - line / bar: ['kind' => 'line'|'bar', 'title' => key, 'unit' => ..., 'labels' => list<string>, 'label_type' => 'day'|'month'|'text',
 *                 'series' => [['key' => string, 'label' => key, 'values' => list<int|float|null>]], 'link'?]
 *  - list: ['kind' => 'list', 'title' => key, 'rows' => [['label' => string, 'value' => string, 'tone'?, 'link'?]], 'empty' => key]
 * Money is in cents (minor units); percent is 0–100 with one decimal.
 */
interface DashboardWidget
{
    /** Place on the page: lower comes first. */
    public function order(): int;

    /**
     * @return array<string, mixed>|null
     */
    public function widget(User $viewer): ?array;
}
