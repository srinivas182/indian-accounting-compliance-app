<?php

declare(strict_types=1);

namespace App\Modules\Companies\Support;

use App\Modules\Approvals\Approvers;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Questions\Models\Question;

/** The left menu. It holds only what this person can open. */
final readonly class Menu
{
    public function __construct(private Approvers $approvers) {}

    /** @return list<array{label: string, href: string, icon: string, count?: int}> */
    public function for(Membership $membership): array
    {
        $questions = Question::query()->waitingFor($membership->user_id)->count();
        $items = [
            ['label' => 'Home', 'path' => '', 'icon' => 'home', 'needs' => []],
            ['label' => 'Money out', 'path' => '/expenses', 'icon' => 'out', 'needs' => [Ability::AddExpenses, Ability::SeeAllExpenses]],
            ['label' => 'To pay', 'path' => '/to-pay', 'icon' => 'clock', 'needs' => [Ability::PayPeople]],
            ['label' => 'Money in', 'path' => '/invoices', 'icon' => 'in', 'needs' => [Ability::SeeInvoices]],
            ['label' => 'Bank and cards', 'path' => '/bank', 'icon' => 'bank', 'needs' => [Ability::SeeBank], 'count' => $membership->may(Ability::MatchBank) ? BankLine::query()->open()->count() : 0],
            ['label' => $membership->may(Ability::PayPeople) ? 'Staff money' : 'My money', 'path' => '/staff-money', 'icon' => 'wallet', 'needs' => [Ability::AddExpenses]],
            ['label' => 'Questions', 'path' => '/questions', 'icon' => 'chat', 'needs' => [Ability::AskQuestions], 'count' => $questions],
            ['label' => 'Month end', 'path' => '/close', 'icon' => 'calendar', 'needs' => [Ability::PayPeople, Ability::CloseMonth]],
            ['label' => 'Profit', 'path' => '/profit', 'icon' => 'chart', 'needs' => [Ability::SeeProfit]],
            ['label' => 'Salaries', 'path' => '/salaries', 'icon' => 'lock', 'needs' => [Ability::SeeSalaries]],
            ['label' => 'People', 'path' => '/people', 'icon' => 'people', 'needs' => [Ability::ManagePeople]],
            ['label' => 'Settings', 'path' => '/settings', 'icon' => 'settings', 'needs' => [Ability::ManageCompany]],
        ];

        if (in_array($membership->role, [Role::Owner, Role::Accountant], true)) {
            $count = $this->toApprove($membership);
            // An accountant sees it only when there is something to do as the backup.
            $count > 0 || $membership->role === Role::Owner
                ? array_splice($items, 1, 0, [['label' => 'Approvals', 'path' => '/approvals', 'icon' => 'check', 'needs' => [], 'count' => $count]])
                : null;
        }

        $menu = [];

        foreach ($items as $item) {
            // Staff see questions only when there is one for them.
            $isAsked = $item['path'] === '/questions' && $questions > 0;

            if ($isAsked || $item['needs'] === [] || array_any($item['needs'], $membership->may(...))) {
                $menu[] = ['label' => $item['label'], 'href' => "/c/{$membership->company_id}{$item['path']}", 'icon' => $item['icon'], ...array_filter(['count' => $item['count'] ?? 0])];
            }
        }

        return $menu;
    }

    private function toApprove(Membership $membership): int
    {
        return Expense::query()->visible()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->get()
            ->filter(fn (Expense $e): bool => $this->approvers->may($membership, $e))->count();
    }
}
