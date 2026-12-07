<?php

use Illuminate\Support\Facades\Route;
use App\Models\Transfer;

Route::redirect('/', '/login');

// Installed-app details (PWA): the agency's name and logo for its users (?a=slug), ours otherwise
Route::get('manifest.webmanifest', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), true) ?: [];
    if ($agency = \App\Support\Brand::agency()) {
        $manifest['name'] = $agency->name;
        $manifest['short_name'] = \Illuminate\Support\Str::limit($agency->name, 24, '');
        $manifest['description'] = $agency->name;
        $manifest['start_url'] = '/a/' . $agency->slug; // opens with the agency's brand
        if ($color = \App\Models\Agency::normalizeColor($agency->color)) {
            $manifest['theme_color'] = $color;
        }
        // Home-screen icon and opening (splash) screen: the agency's logo, or a neutral icon — never our logo.
        // Declared like ours (192 + 512), which phones install reliably.
        $type = match (strtolower(pathinfo((string) ($agency->logo_path ?: 'agency-icon.png'), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', default => 'image/png',
        };
        $manifest['icons'] = array_map(
            fn (string $size) => ['src' => $agency->iconUrl(), 'sizes' => $size, 'type' => $type, 'purpose' => 'any'],
            ['192x192', '512x512']
        );
    }

    return response()->json($manifest, 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->name('brand.manifest');

// An agency's logo, read from the uploads disk by Laravel itself: works whether or not the server has the
// public/storage link (it did not, 2026-12-06: /storage/... answered 404 and the logo showed as a broken image).
Route::get('agency-logo/{agency}', function (\App\Models\Agency $agency) {
    $path = (string) $agency->logo_path;
    $relative = \Illuminate\Support\Str::after($path, 'storage/');
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless(str_starts_with($path, 'storage/') && !str_contains($relative, '..') && $disk->exists($relative), 404);

    return $disk->response($relative, null, ['Cache-Control' => 'public, max-age=604800']);
})->whereNumber('agency')->name('agency.logo');

// «وكالة» entry link: remembers the agency for this browser (name, logo and WhatsApp on the guest pages, and the
// account registered from it), then opens the login page. An unknown or stopped link shows our own brand.
// The agency's entry link: its own sign-in page (/login?a={slug}). Our plain /login always shows ours.
Route::get('a/{slug}', function (string $slug) {
    $agency = \App\Models\Agency::where('slug', $slug)->first();

    return redirect()->route('login', $agency ? ['a' => $agency->slug] : []);
})->name('agency.enter');

Route::group([
    'prefix' => \Mcamara\LaravelLocalization\Facades\LaravelLocalization::setLocale(),
    'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath']
], function () {

    \Livewire\Livewire::setUpdateRoute(function ($handle) {
        return Route::post('/livewire-e92fe52f/update', $handle);
    });

    // Our balance at the bill provider: our main admin only (it was open to visitors)
    Route::get('fatura-test-balance', function (\App\Services\FaturaApiService $api) {
        abort_unless((bool) auth()->user()?->hasRole('Super Admin'), 403);

        return response()->json($api->getDeposit());
    })->middleware('auth');

    // Public Promotional Rates Page
    Route::get('rates', \App\Livewire\Public\ExchangeRates::class)->name('rates.public');
    // Public SIM balance check (no login) — marketing page that embeds the supplier's query page
    Route::get('sim-balance', \App\Livewire\Public\SimBalance::class)->name('sims.balance');
    // Public documentation of the partner API (sent to partners who connect their system)
    Route::get('api-docs', \App\Livewire\Public\ApiDocs::class)->name('api.docs');
    // Also add an alias for /egp
    Route::get('egp', \App\Livewire\Public\ExchangeRates::class)->name('egp.public');

    Route::middleware(['auth', 'verified'])->group(function () {
        // App Selection Route. An agency's users have the packages system only («الوكالة للرصيد»): straight to it.
        Route::get('apps', function () {
            if (auth()->user()->isAgencyMember()) {
                return redirect()->route('sims.dashboard');
            }
            return view('apps-selection');
        })->name('apps');
        
        // Invoices System Route (accessible to all authenticated users as requested; not to an agency's users)
        Route::get('invoices', function () {
            if (auth()->user()->hasAnyRole(['Super Admin', 'Agent'])) {
                return redirect()->route('admin.dashboard');
            }
            if (auth()->user()->isAgencyMember()) {
                return redirect()->route('sims.dashboard');
            }
            return view('dashboard', ['systemContext' => 'invoices']);
        })->name('invoices.dashboard');

        // SIM / Internet packages system
        Route::get('sims', function () {
            $user = auth()->user();
            if ($user->hasAnyRole(['Super Admin', 'Agent'])) {
                return redirect()->route('admin.dashboard', [
                    'activeTab' => $user->can('manage_sims') ? 'sim_orders' : 'sim_buy',
                ]);
            }
            return view('dashboard', ['systemContext' => 'sims']);
        })->name('sims.dashboard');
        
        // Customer routes
        Route::get('dashboard', function () {
            // An agency's users have the packages system only (also where login lands them)
            if (auth()->user()->isAgencyMember()) {
                return redirect()->route('sims.dashboard');
            }
            return view('dashboard', ['systemContext' => 'transfers']);
        })->name('dashboard');
        Route::view('profile', 'profile')->name('profile');
        Route::get('my-payments', \App\Livewire\Customer\CustomerPayments::class)->name('customer.payments');
        // «إدارة مستخدميني»: an agency owner manages his own users (403 for everyone else)
        Route::get('my-users', \App\Livewire\Agency\MyUsers::class)->name('agency.users');

        // Admin routes
        Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
            Route::view('dashboard', 'admin.dashboard')->name('dashboard');
            Route::get('deliver/{number}', \App\Livewire\Admin\DeliverTransfer::class)->name('transfers.deliver');
            Route::get('deposit-requests', \App\Livewire\Admin\DepositRequests::class)->name('deposit-requests');
            Route::get('balance-management', \App\Livewire\Admin\BalanceManagement::class)->name('balance-management');
            Route::get('payments-log', \App\Livewire\Admin\PaymentsLog::class)->name('payments-log');
            Route::get('bill-payments-history', \App\Livewire\Admin\BillPaymentsHistory::class)->name('bill-payments-history');
        });
    });

});

// Public verification route for QR codes
Route::get('transfers/verify/{number}', function ($number) {
    $transfer = Transfer::with(['region', 'branch'])->where('transfer_number', $number)->firstOrFail();
    return view('transfers.verify', compact('transfer'));
})->name('transfers.verify');

// Public route to view receipt as a web page
Route::get('receipts/{number}', function ($number) {
    $transfer = Transfer::where('transfer_number', $number)->firstOrFail();
    
    $currencyName = 'عملة';
    switch (strtoupper($transfer->target_currency)) {
        case 'EGP': $currencyName = 'جنيه مصري'; break;
        case 'TRY': $currencyName = 'ليرة تركية'; break;
        case 'USD': $currencyName = 'دولار أمريكي'; break;
        case 'EUR': $currencyName = 'يورو'; break;
    }

    $amountInWords = \App\Helpers\ArabicNumberToWords::convert((float) round((float) $transfer->received_amount), $currencyName);

    return view('receipts.transfer_v2', compact('transfer', 'amountInWords'));
})->name('receipt.view');

// Public route to view bill payment receipt as a web page
Route::get('bill-receipts/{reference}', function ($reference) {
    $bill = \App\Models\BillPayment::with('user')->where('tahsilat_api_islem_id', $reference)->firstOrFail();
    
    $amountInWords = \App\Helpers\ArabicNumberToWords::convert((float) $bill->amount, 'ليرة تركية');
    
    $companyDetails = \App\Helpers\FaturaCompanyHelper::getDetails($bill->kurum_id);
    $companyName = $companyDetails['name'];
    $categoryName = $companyDetails['category'];

    return view('receipts.bill_payment', compact('bill', 'amountInWords', 'companyName', 'categoryName'));
})->name('bill-receipt.view');

// 🛠️ مسار مؤقت لعرض الفاتورة ببيانات تجريبية لمعاينة التصميم
Route::get('bill-receipts-preview/test', function () {
    $dummyUser = new \App\Models\User(['name' => 'شركة الصرافة والتسديدات السريعة']);
    
    $bill = new \App\Models\BillPayment([
        'tahsilat_api_islem_id' => 'BILL_173456789_1234',
        'abone_no' => '5391234567',
        'fatura_no' => 'INV-987654321',
        'amount' => 1500.50,
        'commission' => 5.00,
        'total_deducted' => 1505.50,
        'api_status' => 'completed',
        'api_status_message' => 'تم الدفع',
    ]);
    
    // Set protected properties directly
    $bill->created_at = now();
    
    // ربط المستخدم الوهمي
    $bill->setRelation('user', $dummyUser);
    
    $amountInWords = \App\Helpers\ArabicNumberToWords::convert((float) $bill->amount, 'ليرة تركية');

    $companyName = 'شركة تجريبية للكهرباء';
    $categoryName = 'تحصيل الكهرباء (Elektrik Tahsilatı)';

    return view('receipts.bill_payment', compact('bill', 'amountInWords', 'companyName', 'categoryName'));
});


// Fallback route to force logout if JS is broken
Route::get('/force-logout', function () {
    // An agency's user goes back to his agency's sign-in page
    $loginUrl = \App\Support\Brand::loginUrl(auth()->user());
    auth()->logout();
    session()->invalidate();
    session()->regenerateToken();
    return redirect($loginUrl);
})->name('force-logout');

// «اشترك في الإشعارات»: the devices that accepted notifications, and the page a tapped notification opens
Route::middleware('auth')->prefix('push')->name('push.')->group(function () {
    Route::get('key', [\App\Http\Controllers\PushSubscriptionController::class, 'key'])->name('key');
    Route::post('subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')->name('subscribe');
    Route::get('open/{notification}', [\App\Http\Controllers\PushSubscriptionController::class, 'open'])->name('open');
});

// Registers the bot's webhook with its secret (TelegramWebhookGuard). Our main admin only: it was open to anyone.
Route::get('/setup-telegram-webhook', function (\Illuminate\Http\Request $request) {
    abort_unless((bool) $request->user()?->hasRole('Super Admin'), 403);

    // The standalone file that bypasses all Laravel middleware; ?laravel=1 for the Laravel route instead
    $url = url($request->has('laravel') ? '/webhook/telegram' : '/telegram-webhook.php');

    return \App\Support\TelegramWebhookGuard::register($url);
})->middleware('auth');

require __DIR__.'/auth.php';
