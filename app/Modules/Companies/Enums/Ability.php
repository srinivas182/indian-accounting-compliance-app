<?php

declare(strict_types=1);

namespace App\Modules\Companies\Enums;

/** Everything a person may be allowed to do. Pages, downloads and the bot all ask this one list. */
enum Ability: string
{
    case AddExpenses = 'add_expenses';
    case SeeAllExpenses = 'see_all_expenses';
    case SeeInvoices = 'see_invoices';
    case MakeInvoices = 'make_invoices';
    case SeeBank = 'see_bank';
    case MatchBank = 'match_bank';
    case SeeProfit = 'see_profit';
    case SeeSalaries = 'see_salaries';
    case DownloadPack = 'download_pack';
    case PayPeople = 'pay_people';
    case AskQuestions = 'ask_questions';
    case ManagePeople = 'manage_people';
    case CloseMonth = 'close_month';
    case ManageCompany = 'manage_company';
}
