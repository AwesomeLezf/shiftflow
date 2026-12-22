<?php

use App\Http\Controllers\Administration\ApprovalWorkflowController;
use App\Http\Controllers\Administration\EmployeeController;
use App\Http\Controllers\Administration\EmployeeSavedViewController;
use App\Http\Controllers\Administration\HolidayCalendarController;
use App\Http\Controllers\Administration\HrFieldController;
use App\Http\Controllers\Administration\LeavePolicyController;
use App\Http\Controllers\Administration\LeavePolicyPreviewController;
use App\Http\Controllers\Administration\LeaveRequestRulesController;
use App\Http\Controllers\Administration\LeaveSettingsController;
use App\Http\Controllers\Administration\LeaveTypeController;
use App\Http\Controllers\Administration\OpeningBalanceController;
use App\Http\Controllers\Administration\OrganizationSettingsController;
use App\Http\Controllers\Administration\SetupGuideController;
use App\Http\Controllers\Administration\TeamController;
use App\Http\Controllers\HrProfileController;
use App\Http\Controllers\LanguagePreferenceController;
use App\Http\Controllers\LeaveApprovalController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveWithdrawalController;
use App\Http\Controllers\NotificationInboxController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\TeamCalendarController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::post('language', [LanguagePreferenceController::class, 'update'])->name('language.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'personal'])->name('dashboard');
    Route::get('team', [WorkspaceController::class, 'team'])
        ->can('view-team-workspace')
        ->name('team.workspace');
    Route::get('hr-profile/{employee}', [HrProfileController::class, 'show'])->whereNumber('employee')->name('hr-profile.show');
    Route::patch('hr-profile/{employee}/fields/{field}', [HrProfileController::class, 'update'])
        ->whereNumber(['employee', 'field'])->name('hr-profile.fields.update');
    Route::get('hr-profile/{employee}/fields/{field}/history', [HrProfileController::class, 'history'])
        ->whereNumber(['employee', 'field'])->name('hr-profile.fields.history');
    Route::get('people', [PeopleController::class, 'index'])->name('people.index');
    Route::get('people/{person}', [PeopleController::class, 'show'])->whereNumber('person')->name('people.show');
    Route::get('team-calendar', [TeamCalendarController::class, 'show'])->name('team-calendar.show');
    Route::get('team-calendar/events', [TeamCalendarController::class, 'events'])->name('team-calendar.events');

    Route::prefix('leave-requests')->name('leave-requests.')->group(function () {
        Route::get('/', [LeaveRequestController::class, 'index'])->name('index');
        Route::get('new', [LeaveRequestController::class, 'create'])->name('create');
        Route::post('preview', [LeaveRequestController::class, 'preview'])->name('preview');
        Route::post('/', [LeaveRequestController::class, 'store'])->name('store');
        Route::get('{leaveRequest}/attachments/{attachment}', [LeaveRequestController::class, 'attachment'])
            ->whereNumber(['leaveRequest', 'attachment'])->name('attachments.show');
        Route::post('{leaveRequest}/withdrawal', [LeaveWithdrawalController::class, 'store'])
            ->whereNumber('leaveRequest')->name('withdrawal.store');
        Route::get('{leaveRequest}', [LeaveRequestController::class, 'show'])->whereNumber('leaveRequest')->name('show');
    });
    Route::get('balances', [LeaveBalanceController::class, 'index'])->name('balances.index');
    Route::get('balances/{balance}', [LeaveBalanceController::class, 'show'])->whereNumber('balance')->name('balances.show');
    Route::get('approvals', [LeaveApprovalController::class, 'index'])->can('view-approvals')->name('approvals.index');
    Route::patch('approvals/{leaveRequest}', [LeaveApprovalController::class, 'decide'])->whereNumber('leaveRequest')->name('approvals.decide');

    Route::get('notifications', [NotificationInboxController::class, 'index'])->name('notifications.index');
    Route::patch('notifications/{notification}', [NotificationInboxController::class, 'read'])
        ->whereUuid('notification')->name('notifications.read');

    Route::pattern('employee', '[0-9]+');
    Route::pattern('team', '[0-9]+');

    Route::prefix('administration')->name('administration.')->can('view-administration')->group(function () {
        Route::get('/', [WorkspaceController::class, 'administration'])->name('workspace');
        Route::get('setup-guide', SetupGuideController::class)->name('setup-guide');

        Route::post('employee-views', [EmployeeSavedViewController::class, 'store'])->name('employee-views.store');
        Route::delete('employees', [EmployeeController::class, 'destroySelected'])->name('employees.destroy-selected');
        Route::resource('employees', EmployeeController::class)
            ->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
        Route::delete('teams', [TeamController::class, 'destroySelected'])->name('teams.destroy-selected');
        Route::resource('teams', TeamController::class)
            ->only(['index', 'create', 'store', 'show', 'update', 'destroy']);

        Route::prefix('leave-policies')->name('leave-policies.')->group(function () {
            Route::get('/', [LeavePolicyController::class, 'index'])->name('index');
            Route::get('create', [LeavePolicyController::class, 'create'])->name('create');
            Route::post('/', [LeavePolicyController::class, 'store'])->name('store');
            Route::get('preview', [LeavePolicyPreviewController::class, 'show'])->name('preview.show');
            Route::post('preview', [LeavePolicyPreviewController::class, 'preview'])->name('preview.calculate');
            Route::post('calculations', [LeavePolicyPreviewController::class, 'record'])->name('preview.record');
            Route::get('{policy}', [LeavePolicyController::class, 'show'])->whereNumber('policy')->name('show');
            Route::post('{policy}/versions', [LeavePolicyController::class, 'storeVersion'])->whereNumber('policy')->name('versions.store');
        });

        Route::get('leave-request-rules', [LeaveRequestRulesController::class, 'index'])->name('leave-request-rules.index');
        Route::patch('leave-request-rules/{leaveType}', [LeaveRequestRulesController::class, 'update'])
            ->whereNumber('leaveType')->name('leave-request-rules.update');

        Route::get('leave-types', [LeaveTypeController::class, 'index'])->name('leave-types.index');
        Route::post('leave-types', [LeaveTypeController::class, 'store'])->name('leave-types.store');
        Route::patch('leave-types/{leaveType}', [LeaveTypeController::class, 'update'])->whereNumber('leaveType')->name('leave-types.update');
        Route::delete('leave-types', [LeaveTypeController::class, 'destroySelected'])->name('leave-types.destroy-selected');
        Route::delete('leave-types/{leaveType}', [LeaveTypeController::class, 'destroy'])->whereNumber('leaveType')->name('leave-types.destroy');

        Route::get('balances', [LeaveBalanceController::class, 'adminIndex'])->name('balances.index');
        Route::get('balances/{balance}', [LeaveBalanceController::class, 'adminShow'])->whereNumber('balance')->name('balances.show');
        Route::post('balances/{balance}/adjustments', [LeaveBalanceController::class, 'adjust'])->whereNumber('balance')->name('balances.adjust');

        Route::get('opening-balances', [OpeningBalanceController::class, 'index'])->name('opening-balances.index');
        Route::post('opening-balances', [OpeningBalanceController::class, 'store'])->name('opening-balances.store');
        Route::get('opening-balances/{balance}', [OpeningBalanceController::class, 'show'])->whereNumber('balance')->name('opening-balances.show');

        Route::get('approval-workflows', [LeaveSettingsController::class, 'workflows'])->name('approval-workflows.index');
        Route::patch('approval-workflows/{leaveType}', [LeaveSettingsController::class, 'updateWorkflow'])->whereNumber('leaveType')->name('approval-workflows.update');

        Route::prefix('holiday-calendars')->name('holiday-calendars.')
            ->where(['calendar' => '[0-9]+', 'holiday' => '[0-9]+'])->group(function () {
                Route::get('/', [HolidayCalendarController::class, 'index'])->name('index');
                Route::post('/', [HolidayCalendarController::class, 'store'])->name('store');
                Route::post('{calendar}/import', [HolidayCalendarController::class, 'import'])->name('import');
                Route::get('{calendar}/import-xml', [HolidayCalendarController::class, 'showXmlImport'])->name('show-xml-import');
                Route::post('{calendar}/import-xml', [HolidayCalendarController::class, 'importXml'])->name('import-xml');
                Route::post('{calendar}/days', [HolidayCalendarController::class, 'storeDay'])->name('days.store');
                Route::delete('{calendar}/days/{holiday}', [HolidayCalendarController::class, 'destroyDay'])->name('days.destroy');
                Route::delete('{calendar}/recurring-days/{holiday}', [HolidayCalendarController::class, 'destroyRecurringDay'])->name('recurring-days.destroy');
            });

        Route::post('approval-workflows/{leaveType}/versions', [ApprovalWorkflowController::class, 'store'])
            ->whereNumber('leaveType')->name('approval-workflows.versions.store');

        Route::get('working-calendar', [LeaveSettingsController::class, 'calendar'])->name('working-calendar.show');
        Route::patch('working-calendar', [LeaveSettingsController::class, 'updateCalendar'])->name('working-calendar.update');

        Route::prefix('hr-fields')->name('hr-fields.')->group(function () {
            Route::get('/', [HrFieldController::class, 'index'])->name('index');
            Route::post('categories', [HrFieldController::class, 'category'])->name('categories.store');
            Route::patch('categories/{category}', [HrFieldController::class, 'category'])->whereNumber('category')->name('categories.update');
            Route::post('categories/{category}/fields', [HrFieldController::class, 'field'])->whereNumber('category')->name('fields.store');
            Route::patch('categories/{category}/fields/{field}', [HrFieldController::class, 'field'])->whereNumber(['category', 'field'])->name('fields.update');
            Route::delete('categories/{category}/fields', [HrFieldController::class, 'destroySelected'])->whereNumber('category')->name('fields.destroy-selected');
            Route::delete('categories/{category}/fields/{field}', [HrFieldController::class, 'destroyField'])->whereNumber(['category', 'field'])->name('fields.destroy');
        });

        Route::get('settings', [OrganizationSettingsController::class, 'show'])->name('settings.show');
        Route::patch('settings', [OrganizationSettingsController::class, 'update'])->name('settings.update');

        Route::prefix('catalog/{catalog}')->name('catalog.')->whereIn('catalog', ['positions', 'locations', 'contract-types'])->group(function () {
            Route::get('/', [OrganizationSettingsController::class, 'catalog'])->name('index');
            Route::post('/', [OrganizationSettingsController::class, 'storeEntry'])->name('store');
            Route::patch('{entry}', [OrganizationSettingsController::class, 'updateEntry'])->whereNumber('entry')->name('update');
            Route::delete('/', [OrganizationSettingsController::class, 'destroySelected'])->name('destroy-selected');
            Route::delete('{entry}', [OrganizationSettingsController::class, 'destroyEntry'])->whereNumber('entry')->name('destroy');
        });
    });
});

require __DIR__.'/settings.php';
