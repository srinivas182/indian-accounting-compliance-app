<?php

declare(strict_types=1);

namespace App\Modules\Companies\Support;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;

/** The left menu. It holds only what this person can open. */
final class Menu
{
    /** @return list<array{label: string, href: string, icon: string, count?: int}> */
    public function for(Membership $membership): array
    {
        $items = [
            ['label' => 'Home', 'path' => '', 'icon' => 'home', 'needs' => []],
            ['label' => 'Money out', 'path' => '/expenses', 'icon' => 'out', 'needs' => [Ability::AddExpenses, Ability::SeeAllExpenses]],
            ['label' => 'People', 'path' => '/people', 'icon' => 'people', 'needs' => [Ability::ManagePeople]],
            ['label' => 'Settings', 'path' => '/settings', 'icon' => 'settings', 'needs' => [Ability::ManageCompany]],
        ];

        $menu = [];

        foreach ($items as $item) {
            if ($item['needs'] === [] || array_any($item['needs'], $membership->may(...))) {
                $menu[] = ['label' => $item['label'], 'href' => "/c/{$membership->company_id}{$item['path']}", 'icon' => $item['icon']];
            }
        }

        return $menu;
    }
}
