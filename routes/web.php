<?php

declare(strict_types=1);

use App\Modules\Approvals\Http\ApprovalController;
use App\Modules\Approvals\Http\ApprovalLinkController;
use App\Modules\Bank\Http\BankController;
use App\Modules\Bank\Http\LineController;
use App\Modules\Bot\Http\AskController;
use App\Modules\Bot\Http\WhatsAppHook;
use App\Modules\Companies\Http\ChooseCompany;
use App\Modules\Companies\Http\SetupController;
use App\Modules\Companies\Http\ShowCompanyHome;
use App\Modules\Dashboard\Http\ProfitController;
use App\Modules\EmailBills\Http\ReceiveEmail;
use App\Modules\Expenses\Http\BillController;
use App\Modules\Expenses\Http\CategoryController;
use App\Modules\Expenses\Http\ExpenseController;
use App\Modules\History\Http\HistoryController;
use App\Modules\Hq\Http\HqController;
use App\Modules\Identity\Http\SignInController;
use App\Modules\Identity\Http\YouController;
use App\Modules\Invoices\Http\CustomerController;
use App\Modules\Invoices\Http\InvoiceController;
use App\Modules\Invoices\Http\PublicInvoiceController;
use App\Modules\Invoices\Http\ReceiptController;
use App\Modules\Months\Http\MonthController;
use App\Modules\Notices\Http\NoticeController;
use App\Modules\Packs\Http\PackController;
use App\Modules\People\Http\InviteController;
use App\Modules\People\Http\PeopleController;
use App\Modules\Plans\Http\PlanController;
use App\Modules\Plans\Http\RazorpayHook;
use App\Modules\Questions\Http\QuestionController;
use App\Modules\Review\Http\ReviewController;
use App\Modules\Salaries\Http\SalaryController;
use App\Modules\Settings\Http\SettingsController;
use App\Modules\StaffMoney\Http\StaffMoneyController;
use App\Modules\TaxDates\Http\TaxDateController;
use App\Modules\ToPay\Http\ToPayController;
use App\Modules\Vouchers\Http\VoucherController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->controller(SignInController::class)->group(function (): void {
    Route::get('/', 'show')->name('sign-in');
    Route::post('/sign-in', 'send');
    Route::get('/sign-in/code', 'showCode')->name('sign-in.code');
    Route::post('/sign-in/code', 'check')->middleware('throttle:30,1');
    Route::post('/sign-in/resend', 'resend')->name('sign-in.resend');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/sign-out', [SignInController::class, 'out'])->name('sign-out');
    Route::get('/home', ChooseCompany::class)->name('home');

    Route::controller(SetupController::class)->group(function (): void {
        Route::get('/start', 'show')->name('setup');
        Route::post('/start', 'save');
        Route::post('/start/gst', 'checkGst')->middleware('throttle:20,1');
        Route::post('/start/clear', 'clear');
    });
});

Route::controller(InviteController::class)->middleware('throttle:30,1')->group(function (): void {
    Route::get('/invite/{companyId}/{token}', 'show')->name('invite');
    Route::post('/invite/{companyId}/{token}', 'accept');
});

Route::post('/hooks/razorpay', RazorpayHook::class)->middleware('throttle:300,1');

Route::middleware(['auth', 'hq'])->prefix('hq')->controller(HqController::class)->group(function (): void {
    Route::get('/', 'index')->name('hq');
    Route::post('/companies/{id}/plan', 'setPlan')->whereUuid('id');
    Route::post('/companies/{id}/payment', 'payment')->whereUuid('id');
    Route::post('/plans/{code}', 'price')->where('code', '[a-z]+');
});

Route::controller(WhatsAppHook::class)->prefix('hooks/whatsapp')->group(function (): void {
    Route::get('/', 'confirm')->middleware('throttle:30,1');
    Route::post('/', 'receive')->middleware('throttle:1200,1');
});
Route::post('/hooks/brevo-email/{secret}', ReceiveEmail::class)->middleware('throttle:300,1');

Route::get('/i/{companyId}/{token}', PublicInvoiceController::class)->middleware('throttle:30,1')->name('invoice.public');

Route::controller(ApprovalLinkController::class)->middleware('throttle:30,1')->group(function (): void {
    Route::get('/approve/{companyId}/{token}', 'show')->name('approval.link');
    Route::post('/approve/{companyId}/{token}', 'decide');
});

Route::middleware(['auth', 'company', 'plan'])->prefix('c/{company}')->group(function (): void {
    Route::get('/', ShowCompanyHome::class)->name('company.home');

    Route::middleware('may:manage_company')->controller(SetupController::class)->group(function (): void {
        Route::get('/setup/sells', 'showSells')->name('setup.sells');
        Route::post('/setup/sells', 'saveSells');
    });

    Route::middleware('may:manage_people')->controller(PeopleController::class)->group(function (): void {
        Route::get('/setup/people', 'setup')->name('setup.people');
        Route::post('/setup/people', 'finishSetup');
        Route::get('/people', 'index')->name('people');
        Route::post('/people/invites', 'invite')->middleware('throttle:60,60');
        Route::post('/people/invites/{id}/again', 'inviteAgain')->middleware('throttle:20,60')->whereUuid('id');
        Route::delete('/people/invites/{id}', 'cancelInvite')->whereUuid('id');
        Route::put('/people/{id}', 'change')->whereUuid('id');
        Route::delete('/people/{id}', 'remove')->whereUuid('id');
        Route::post('/people/{id}/preview', 'startPreview')->whereUuid('id');
    });
    Route::middleware('may:manage_company')->group(function (): void {
        Route::get('/settings/history', [HistoryController::class, 'index'])->name('history');
        Route::get('/settings/history/download', [HistoryController::class, 'download']);
        Route::post('/settings/undo/{id}', [SettingsController::class, 'undo'])->name('settings.undo')->whereUuid('id');
        Route::get('/settings/categories', [CategoryController::class, 'index']);
        Route::post('/settings/categories', [CategoryController::class, 'store']);
        Route::put('/settings/categories/{id}', [CategoryController::class, 'update'])->whereUuid('id');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::get('/settings/{page}', [SettingsController::class, 'edit']);
        Route::put('/settings/{page}', [SettingsController::class, 'save']);
    });

    Route::middleware('may:add_expenses,see_all_expenses')->controller(ExpenseController::class)->prefix('expenses')->group(function (): void {
        Route::get('/', 'index')->name('expenses');
        Route::middleware('may:add_expenses')->group(function (): void {
            Route::get('/new', 'create')->name('expenses.new');
            Route::post('/', 'store');
            Route::get('/{id}/edit', 'edit')->name('expenses.edit')->whereUuid('id');
            Route::put('/{id}', 'update')->whereUuid('id');
            Route::post('/{id}/split', 'split')->whereUuid('id');
            Route::post('/{id}/no-bill', 'noBill')->whereUuid('id');
            Route::post('/{id}/cancel', 'cancel')->name('expenses.cancel')->whereUuid('id');
            Route::post('/{id}/restore', 'restore')->name('expenses.restore')->whereUuid('id');
        });
        Route::get('/{id}', 'show')->name('expenses.show')->whereUuid('id');
    });

    Route::controller(BillController::class)->group(function (): void {
        Route::middleware('may:add_expenses')->group(function (): void {
            Route::get('/bills', 'inbox')->name('bills');
            Route::post('/bills', 'store')->middleware('throttle:60,1');
            Route::post('/expenses/{id}/bill', 'attach')->middleware('throttle:60,1')->whereUuid('id');
        });
        Route::get('/expenses/{id}/bill', 'file')->middleware('may:add_expenses,see_all_expenses')->whereUuid('id');
    });

    Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('may:pay_people')->name('approvals');
    Route::post('/expenses/{id}/decide', [ApprovalController::class, 'decide'])->whereUuid('id');
    Route::post('/expenses/{id}/comments', [ApprovalController::class, 'comment'])->middleware('throttle:30,1')->whereUuid('id');
    Route::get('/vouchers/{id}', [VoucherController::class, 'show'])->name('voucher')->whereUuid('id');

    Route::middleware('may:add_expenses')->controller(StaffMoneyController::class)->prefix('staff-money')->group(function (): void {
        Route::get('/', 'index')->name('staff-money');
        Route::get('/slips/{id}', 'slip')->whereUuid('id');
        Route::post('/cancel/{kind}/{id}', 'cancel')->name('staff-money.cancel')->whereIn('kind', ['advance', 'payback'])->whereUuid('id');
        Route::get('/{id}', 'person')->name('staff-money.person')->whereUuid('id');
        Route::post('/{id}/pay', 'pay')->whereUuid('id');
        Route::post('/{id}/advance', 'advance')->whereUuid('id');
    });

    Route::middleware('may:see_invoices')->prefix('invoices')->controller(InvoiceController::class)->group(function (): void {
        Route::get('/', 'index')->name('invoices');
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers');
        Route::get('/tds', [ReceiptController::class, 'tds'])->name('tds');
        Route::get('/tds/download', [ReceiptController::class, 'downloadTds']);
        Route::get('/receipts/{id}/fira', [ReceiptController::class, 'firaFile'])->whereUuid('id');
        Route::middleware('may:make_invoices')->group(function (): void {
            Route::get('/suggest-code', 'suggestCode');
            Route::post('/customers', [CustomerController::class, 'store']);
            Route::put('/customers/{id}', [CustomerController::class, 'update'])->whereUuid('id');
            Route::get('/new', 'create')->name('invoices.new');
            Route::post('/', 'store');
            Route::get('/{id}/edit', 'edit')->name('invoices.edit')->whereUuid('id');
            Route::put('/{id}', 'update')->whereUuid('id');
            Route::delete('/{id}', 'destroy')->whereUuid('id');
            Route::post('/{id}/final', 'makeFinal')->whereUuid('id');
            Route::post('/{id}/send', 'send')->middleware('throttle:30,1')->whereUuid('id');
            Route::post('/{id}/sent', 'markSent')->whereUuid('id');
            Route::post('/{id}/note', 'note')->whereUuid('id');
            Route::post('/{id}/receive', 'receive')->whereUuid('id');
            Route::post('/receipts/{id}/fira', [ReceiptController::class, 'fira'])->whereUuid('id');
            Route::post('/receipts/{id}/charges', [ReceiptController::class, 'charges'])->whereUuid('id');
            Route::post('/receipts/{id}/cancel', 'cancelReceipt')->name('invoices.receipt.cancel')->whereUuid('id');
        });
        Route::get('/{id}', 'show')->name('invoices.show')->whereUuid('id');
        Route::get('/{id}/pdf', 'pdf')->whereUuid('id');
    });

    Route::middleware('may:see_bank')->prefix('bank')->group(function (): void {
        Route::get('/', [BankController::class, 'index'])->name('bank');
        Route::get('/lines/{id}', [LineController::class, 'show'])->name('bank.line')->whereUuid('id');
        Route::middleware('may:match_bank')->group(function (): void {
            Route::controller(BankController::class)->group(function (): void {
                Route::post('/accounts', 'addAccount');
                Route::post('/statements', 'upload')->middleware('throttle:30,1');
                Route::get('/statements/{id}', 'check')->name('bank.statement')->whereUuid('id');
                Route::post('/statements/{id}/columns', 'columns')->whereUuid('id');
                Route::post('/statements/{id}/add', 'add')->whereUuid('id');
                Route::delete('/statements/{id}', 'remove')->whereUuid('id');
            });
            Route::controller(LineController::class)->prefix('lines/{id}')->whereUuid('id')->group(function (): void {
                Route::post('/yes', 'yes');
                Route::post('/no', 'no');
                Route::post('/link', 'link');
                Route::post('/explain', 'explain');
                Route::post('/expense', 'expense');
                Route::post('/undo', 'undo')->name('bank.undo');
            });
        });
    });

    Route::controller(QuestionController::class)->prefix('questions')->group(function (): void {
        Route::get('/', 'index')->name('questions');
        Route::post('/', 'store')->middleware('may:ask_questions');
        Route::post('/{id}/answer', 'answer')->whereUuid('id');
        Route::post('/{id}/close', 'close')->whereUuid('id');
    });

    Route::controller(MonthController::class)->prefix('close')->group(function (): void {
        Route::get('/', 'show')->middleware('may:pay_people,close_month')->name('close');
        Route::post('/', 'close')->middleware('may:close_month');
        Route::post('/open', 'open')->middleware('may:close_month');
        Route::post('/ready', 'ready')->middleware('may:pay_people');
    });

    Route::middleware('may:download_pack')->controller(PackController::class)->prefix('close/packs')->group(function (): void {
        Route::get('/', 'index')->name('packs');
        Route::post('/', 'store');
        Route::get('/{id}', 'download')->whereUuid('id');
    });

    Route::middleware('may:see_invoices')->controller(TaxDateController::class)->prefix('close/tax-dates')->group(function (): void {
        Route::get('/', 'index')->name('tax-dates');
        Route::post('/done', 'done');
        Route::post('/undo', 'undo')->name('tax-dates.undo');
    });

    Route::middleware('may:see_profit')->controller(ProfitController::class)->prefix('profit')->group(function (): void {
        Route::get('/', 'show')->name('profit');
        Route::get('/download', 'download');
    });

    Route::middleware('may:see_profit')->controller(ReviewController::class)->prefix('profit/review')->group(function (): void {
        Route::get('/', 'show')->name('review');
        Route::post('/dismiss', 'dismiss');
        Route::post('/bring-back', 'bringBack')->name('review.bring-back');
        Route::post('/ask-ca', 'askCa')->middleware('may:ask_questions');
    });

    Route::middleware('may:manage_company')->controller(PlanController::class)->prefix('plan')->group(function (): void {
        Route::get('/', 'show')->name('plan');
        Route::post('/pay', 'pay')->middleware('throttle:20,1');
    });

    Route::post('/ask', AskController::class)->middleware('throttle:60,1');

    Route::controller(NoticeController::class)->prefix('notices')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/{id}/hide', 'hide')->whereUuid('id');
    });

    Route::middleware('may:pay_people')->controller(ToPayController::class)->prefix('to-pay')->group(function (): void {
        Route::get('/', 'index')->name('to-pay');
        Route::post('/{id}/paid', 'paid')->whereUuid('id');
        Route::post('/{id}/not-paid', 'notPaid')->name('to-pay.not-paid')->whereUuid('id');
    });

    Route::middleware('may:see_salaries')->controller(SalaryController::class)->prefix('salaries')->group(function (): void {
        Route::get('/', 'index')->name('salaries');
        Route::post('/', 'store')->middleware('may:pay_people');
        Route::get('/{id}/file', 'file')->whereUuid('id');
    });

    Route::controller(YouController::class)->prefix('you')->group(function (): void {
        Route::get('/', 'show')->name('you');
        Route::put('/', 'rename');
        Route::post('/contact', 'sendContactCode')->middleware('throttle:10,1');
        Route::put('/contact', 'saveContact')->middleware('throttle:30,1');
        Route::delete('/contact', 'forgetContact');
        Route::delete('/devices', 'endOthers');
        Route::delete('/devices/{id}', 'endDevice')->whereUuid('id');
    });

    Route::post('/people/preview/stop', [PeopleController::class, 'stopPreview'])->name('people.preview.stop');
});

// The parts every screen is made from. Only for people building the app.
if (! app()->isProduction()) {
    Route::get('/design-kit', fn () => Inertia::render('design-kit'))->name('design-kit');
}
