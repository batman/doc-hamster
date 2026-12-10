<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

use App\Modules\Module as DocHamsterModule;
use App\Modules\ModuleContext;
use DocHamsterModules\Jahresabschluss\Http\AdjustmentsController;
use DocHamsterModules\Jahresabschluss\Http\StatementsController;
use Illuminate\Support\Facades\Route;

/**
 * Jahresabschluss (point 74): a draft of the year's financial statements in English, computed from the bookings of the
 * company accounts and the receipts – with checks, a tax estimate, a PDF and a number list. docHamster itself stays a
 * receipt app (D-019 no AI: every figure is computed by the Ledger).
 */
final class Module implements DocHamsterModule
{
    public function register(ModuleContext $context): void
    {
        $context->routes(static function (): void {
            Route::controller(StatementsController::class)->group(static function (): void {
                Route::get('/', 'view')->name('view');
                Route::get('settings', 'show')->name('settings');
                Route::post('settings/mark', 'mark')->name('mark');
                Route::post('settings/rate', 'settings')->name('rate');
                Route::post('settings/rule', 'rule')->name('rule');
                Route::post('settings/choose', 'choose')->name('choose');
                Route::post('settings/opening', 'opening')->name('opening');
                Route::post('settings/entries', 'entry')->name('entry');
                Route::post('settings/entries/{id}/delete', 'forget')->name('entry.delete');
                Route::get('pdf', 'pdf')->middleware('throttle:10,1')->name('pdf');
                Route::get('numbers', 'csv')->middleware('throttle:10,1')->name('csv');
            });
            // Point 82: assets to depreciate (A184) and bookings split over lines (A185).
            Route::controller(AdjustmentsController::class)->group(static function (): void {
                Route::post('settings/assets', 'asset')->name('asset');
                Route::post('settings/assets/{id}/delete', 'removeAsset')->name('asset.delete');
                Route::post('settings/splits', 'split')->name('split');
                Route::post('settings/splits/{id}/delete', 'removeSplit')->name('split.delete');
            });
        });
        $context->settingsPage('Jahresabschluss', __('m-jahresabschluss::texts.page_text'), 'calculator', 'settings');
        // Point 77: the owner gives "Jahresabschluss ansehen" per role (e.g. the tax advisor) – look and download only.
        $context->roleRight('view', __('m-jahresabschluss::texts.right_view'));
        $context->menuEntry('Jahresabschluss', 'calculator', 'view', static fn (): bool => $context->can('view'));
        // Point 83: the assistant proposes lines and year-end entries; the owner decides under Vorschläge.
        Assistant::register($context);
    }
}
