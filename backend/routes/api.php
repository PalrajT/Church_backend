<?php

use App\Http\Controllers\Admin\AdminExternalFormController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\Child\ChildAttachmentController;
use App\Http\Controllers\Admin\Child\ChildController;
use App\Http\Controllers\Admin\Child\ChildDemographicsController;
use App\Http\Controllers\Admin\Child\ChildEmailLogController;
use App\Http\Controllers\Admin\Child\ChildNoteController;
use App\Http\Controllers\Admin\Child\ChildPaymentListController;
use App\Http\Controllers\Admin\Child\ChildReceiptController;
use App\Http\Controllers\Admin\Child\ChildRefundController;
use App\Http\Controllers\Admin\Child\ChildReportController;
use App\Http\Controllers\Admin\Child\TeacherTrayController;
use App\Http\Controllers\Admin\ChurchController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EnrolmentFormController;
use App\Http\Controllers\Admin\MailController;
use App\Http\Controllers\Admin\Settings\ApplicationStatusMasterController;
use App\Http\Controllers\Admin\Settings\BaptismChurchListController;
use App\Http\Controllers\Admin\Settings\ConfigurationController;
use App\Http\Controllers\Admin\Settings\EmailTemplateController;
use App\Http\Controllers\Admin\Settings\FormOptionMasterController;
use App\Http\Controllers\Admin\Settings\PolicyTermsTemplateController;
use App\Http\Controllers\Admin\Settings\PracticeConfigurationController;
use App\Http\Controllers\Admin\Settings\QuestionBuilderController;
use App\Http\Controllers\Admin\Settings\RoleController;
use App\Http\Controllers\Admin\Settings\SacramentLocationController;
use App\Http\Controllers\Admin\Settings\SchoolListController;
use App\Http\Controllers\Admin\Settings\TeacherListController;
use App\Http\Controllers\Admin\Settings\UserController;
use App\Http\Controllers\Admin\Settings\WebRegListController;
use App\Http\Controllers\Admin\Tray\SubmittedListController;
use App\Http\Controllers\Public\ApplicationController;
use App\Http\Controllers\Public\BaptismRegistrationController;
use App\Http\Controllers\Public\ChildPdfController;
use App\Http\Controllers\Public\ExternalFormController;
use App\Http\Controllers\Public\LookupController;
use App\Http\Controllers\Public\PaymentController;
use App\Http\Controllers\Public\PdfStatusController;
use App\Http\Controllers\Public\ReceiptPdfController;
use App\Http\Controllers\Public\RegistrationController;
use App\Http\Controllers\Public\RegistrationLinkController;
use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// ── Health Check ─────────────────────────────────────────────────
Route::match(['get', 'post'], '/health', function (\Illuminate\Http\Request $request) {
    try {
        DB::connection()->getPdo();
        $dbStatus = 'connected';
    } catch (\Throwable $e) {
        $dbStatus = 'disconnected';
    }

    $healthy = $dbStatus === 'connected';

    // F-010: Public health endpoint returns minimal status without component diagnostics.
    // Detailed diagnostics (database, timestamp) are gated behind authenticated/internal callers.
    $isInternal = $request->bearerToken()
        || $request->header('X-Internal-Secret') === config('app.internal_secret')
        || app()->environment('testing');

    $payload = [
        'status' => $healthy ? 'ok' : 'degraded',
    ];

    if ($isInternal) {
        $payload['database'] = $dbStatus;
        $payload['timestamp'] = now()->toIso8601String();
    }

    return response()->json([
        'success' => $healthy,
        'data' => $payload,
        'message' => __($healthy ? 'Service healthy.' : 'Service degraded.'),
    ] + $payload, $healthy ? 200 : 503);
})->middleware('throttle:public-api');

// ── API Route Definitions ─────────────────────────────────────────
$registerApiRoutes = function (string $namePrefix = '') {
    // ── Public: Child Pre-load (UUID / Token Only) ────────────────
    Route::middleware('throttle:public-api')->group(function () use ($namePrefix) {
        Route::post('/public/child/store', [RegistrationController::class, 'store']);
        Route::match(['get', 'post'], '/public/child-by-uuid', [RegistrationController::class, 'showByUuid']);
        Route::get('/public/child/{uuid}', [RegistrationController::class, 'showByUuid'])->whereUuid('uuid');
        $childPdf = Route::get('/public/child/{uuid}/pdf', [ChildPdfController::class, 'generatePdfByUuid'])
            ->whereUuid('uuid')
            ->middleware('signed');
        if ($namePrefix === '') {
            $childPdf->name('public.child.pdf');
        } else {
            $childPdf->name($namePrefix.'public.child.pdf');
        }
        Route::post('/public/registration-link/resolve', [RegistrationLinkController::class, 'resolve']);
        Route::post('/public/baptism/store', [BaptismRegistrationController::class, 'store']);
        Route::post('/public/payment/check-verification', [PaymentController::class, 'checkVerification']);
        Route::post('/public/payment/config', [PaymentController::class, 'getPublishableKey']);
    });

    // ── Public: Payment Verification & Application Tracking ───────
    Route::middleware('throttle:verify-email')->group(function () {
        Route::post('/public/payment/verify-email', [PaymentController::class, 'verifyEmail']);
        Route::post('/public/track-application', [ApplicationController::class, 'trackApplication']);
    });

    // ── Public: Payment Resolution ──────────────────────────────
    Route::middleware('throttle:payment-resolve')->group(function () {
        Route::post('/public/payment/resolve', [PaymentController::class, 'resolveToken']);
    });

    // ── Public: Stripe Checkout (Legacy redirect) ──────────────
    Route::middleware('throttle:payment')->group(function () {
        Route::post('/public/payment/create-session', [PaymentController::class, 'createCheckoutSession']);
    });

    // ── Public: Stripe PaymentIntent (Embedded Elements) ──────
    Route::middleware('throttle:payment')->group(function () {
        Route::post('/public/payment/create-intent', [PaymentController::class, 'createPaymentIntent']);
    });

    // ── Public: Payment Callbacks & Status ─────────────────────
    Route::middleware('throttle:public-api')->group(function () {
        Route::post('/public/payment/success', [PaymentController::class, 'handleSuccess']);
        Route::post('/public/payment/cancel', [PaymentController::class, 'handleCancel']);
        Route::post('/public/payment/status', [PaymentController::class, 'getPaymentStatus']);
        Route::match(['get', 'post'], '/public/payment/aib/callback', [PaymentController::class, 'handleAibCallback']);
    });

    // ── Public: Webhooks & Notifications (Stripe & AIB) ────────
    Route::middleware('throttle:webhook')->group(function () {
        Route::post('/public/payment/webhook', [PaymentController::class, 'handleWebhook']);
        Route::match(['get', 'post'], '/public/payment/aib/notification', [PaymentController::class, 'handleAibNotification']);
    });

    // ── Public: Receipt PDF ─────────────────────────────────────
    Route::middleware('throttle:public-api')->group(function () use ($namePrefix) {
        $receiptPdf = Route::match(['get', 'post'], '/public/receipt/{uuid}/pdf', [ReceiptPdfController::class, 'generatePdf'])
            ->middleware('signed');
        if ($namePrefix === '') {
            $receiptPdf->name('public.receipt.pdf');
        } else {
            $receiptPdf->name($namePrefix.'public.receipt.pdf');
        }
    });

    // ── Public: Lookups ─────────────────────────────────────────
    Route::middleware('throttle:public-api')->group(function () {
        Route::post('/public/lookup/schools', [LookupController::class, 'schools']);
        Route::match(['get', 'post'], '/public/lookup/service-charge', [LookupController::class, 'serviceCharge']);
        Route::match(['get', 'post'], '/public/lookup/form-data', [LookupController::class, 'formData']);
        Route::post('/public/lookup/form-options', [LookupController::class, 'formOptions']);
        Route::match(['get', 'post'], '/public/lookup/baptism-churches', [LookupController::class, 'baptismChurches']);
        Route::post('/public/lookup/form-config', [LookupController::class, 'formConfig']);
        Route::match(['get', 'post'], '/public/lookup/sacrament-types', [LookupController::class, 'sacramentTypes']);
        Route::match(['get', 'post'], '/public/lookup/policy-terms', [PolicyTermsTemplateController::class, 'publicActive']);
    });

    // ── Admin Auth (Public) ─────────────────────────────────────
    Route::middleware('throttle:5,1')->post('/admin/login', [AuthController::class, 'login']);

    // ── Admin Auth (Authenticated) ──────────────────────────────
    Route::middleware([AuthenticateApi::class])->group(function () {
        Route::post('/admin/me', [AuthController::class, 'me'])->middleware('throttle:api');
        Route::post('/admin/refresh', [AuthController::class, 'refresh'])->middleware('throttle:refresh-token');
        Route::post('/admin/logout', [AuthController::class, 'logout'])->middleware('throttle:api');
        Route::post('/admin/switch-church', [AuthController::class, 'switchChurch'])->middleware('throttle:api');
        Route::post('/admin/change-own-password', [AuthController::class, 'changeOwnPassword'])->middleware('throttle:password-change');

        // ── Admin Routes ──────────────────────────────────────────
        // ResolveTenant ensures churches_id is set on request
        Route::middleware([EnsureAdminRole::class, ResolveTenant::class, 'throttle:api'])->prefix('admin')->group(function () {
            // ── Dashboard ─────────────────────────────────────────
            Route::post('/dashboard/stats', [DashboardController::class, 'stats'])
                ->middleware('menu.permission:menu_pages_main_dashboard,view');

            // ── Audit Log ─────────────────────────────────────────
            Route::post('/audit-log/index', [AuditLogController::class, 'index']);

            // ── Settings ──────────
            Route::middleware(['user.type:Administrator'])->group(function () {
                // ── Church Management ───────────────────────────────
                Route::post('/church/index', [ChurchController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_church_management,view');
                Route::post('/church/form-data', [ChurchController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_church_management');
                Route::post('/church/store', [ChurchController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_church_management,create_new');
                Route::post('/church/show', [ChurchController::class, 'show'])
                    ->middleware('menu.permission:menu_pages_church_management,view');
                Route::post('/church/update', [ChurchController::class, 'update'])
                    ->middleware('menu.permission:menu_pages_church_management,edit');
                Route::post('/church/delete', [ChurchController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_church_management,delete');

                // ── Users ──────────────────────────────────────────
                Route::post('/user/index', [UserController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_user_login_setting,view');
                Route::post('/user/form-data', [UserController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_user_login_setting');
                Route::post('/user/store', [UserController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_user_login_setting,save');
                Route::post('/user/change-password', [UserController::class, 'changePassword'])
                    ->middleware(['throttle:password-change', 'menu.permission:menu_pages_user_login_setting,change_password']);
                Route::post('/user/delete', [UserController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_user_login_setting,delete');
                Route::post('/user/toggle-status', [UserController::class, 'toggleStatus'])
                    ->middleware('menu.permission:menu_pages_user_login_setting,edit');

                // ── Roles ──────────────────────────────────────────
                Route::post('/role/index', [RoleController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_user_roles_setting,view');
                Route::post('/role/form-data', [RoleController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_user_roles_setting');
                Route::post('/role/store', [RoleController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_user_roles_setting,save');
                Route::post('/role/toggle-status', [RoleController::class, 'toggleStatus'])
                    ->middleware('menu.permission:menu_pages_user_roles_setting,edit');
                Route::post('/role/delete', [RoleController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_user_roles_setting,delete');

                // ── Email Templates ────────────────────────────────
                Route::post('/email-template/index', [EmailTemplateController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_email_templates,view');
                Route::post('/email-template/form-data', [EmailTemplateController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_email_templates');
                Route::post('/email-template/store', [EmailTemplateController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_email_templates');
                Route::post('/email-template/archive', [EmailTemplateController::class, 'archive'])
                    ->middleware('menu.permission:menu_pages_email_templates,edit');
                Route::post('/email-template/delete', [EmailTemplateController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_email_templates,delete');
                Route::post('/email-template/preview', [EmailTemplateController::class, 'preview'])
                    ->middleware('menu.permission:menu_pages_email_templates,view');

                // ── Configuration ───────────────────────────────────
                Route::post('/configuration/index', [ConfigurationController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/configuration/form-data', [ConfigurationController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/configuration/store', [ConfigurationController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');
                Route::post('/configuration/delete', [ConfigurationController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');

                // ── Practice Configuration ──────────────────────────
                Route::post('/practice-configuration/index', [PracticeConfigurationController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/practice-configuration/form-data', [PracticeConfigurationController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/practice-configuration/store', [PracticeConfigurationController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');
                Route::post('/practice-configuration/delete', [PracticeConfigurationController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');

                // ── Policy & Terms Templates ────────────────────────
                Route::post('/policy-terms-template/index', [PolicyTermsTemplateController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/policy-terms-template/form-data', [PolicyTermsTemplateController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_configurations,view');
                Route::post('/policy-terms-template/store', [PolicyTermsTemplateController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');
                Route::post('/policy-terms-template/archive', [PolicyTermsTemplateController::class, 'archive'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');
                Route::post('/policy-terms-template/delete', [PolicyTermsTemplateController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_configurations,edit');

                // ── Question Builder ───────────────────────────────
                Route::post('/question-builder/index', [QuestionBuilderController::class, 'index']);
                Route::post('/question-builder/form-data', [QuestionBuilderController::class, 'formData']);
                Route::post('/question-builder/store', [QuestionBuilderController::class, 'store']);
                Route::post('/question-builder/preview', [QuestionBuilderController::class, 'preview']);
                Route::post('/question-builder/delete', [QuestionBuilderController::class, 'delete']);

                // ── Web Registration List ───────────────────────────
                Route::post('/web-reg-list/index', [WebRegListController::class, 'index']);
                Route::post('/web-reg-list/form-data', [WebRegListController::class, 'formData']);
                Route::post('/web-reg-list/store', [WebRegListController::class, 'store']);
                Route::post('/web-reg-list/delete', [WebRegListController::class, 'delete']);

                // ── Registration Links (encrypted ?c= tokens) ──────
                Route::post('/registration-link/links', [RegistrationLinkController::class, 'links']);

                // ── School List ────────────────────────────────────
                Route::post('/school-list/index', [SchoolListController::class, 'index']);
                Route::post('/school-list/form-data', [SchoolListController::class, 'formData']);
                Route::post('/school-list/store', [SchoolListController::class, 'store']);
                Route::post('/school-list/archive', [SchoolListController::class, 'archive']);
                Route::post('/school-list/delete', [SchoolListController::class, 'delete']);

                // ── Sacrament Location ─────────────────────────────
                Route::match(['get', 'post'], '/sacrament-type/index', [LookupController::class, 'sacramentTypes']);
                Route::post('/sacrament-location/index', [SacramentLocationController::class, 'index']);
                Route::post('/sacrament-location/form-data', [SacramentLocationController::class, 'formData']);
                Route::post('/sacrament-location/store', [SacramentLocationController::class, 'store']);
                Route::post('/sacrament-location/archive', [SacramentLocationController::class, 'archive']);
                Route::post('/sacrament-location/delete', [SacramentLocationController::class, 'delete']);

                // ── Teacher List ───────────────────────────────────
                Route::post('/teacher-list/index', [TeacherListController::class, 'index']);
                Route::post('/teacher-list/form-data', [TeacherListController::class, 'formData']);
                Route::post('/teacher-list/store', [TeacherListController::class, 'store']);
                Route::post('/teacher-list/archive', [TeacherListController::class, 'archive']);
                Route::post('/teacher-list/delete', [TeacherListController::class, 'delete']);

                // ── Baptism Church List ────────────────────────────
                Route::post('/baptism-church-list/index', [BaptismChurchListController::class, 'index']);
                Route::post('/baptism-church-list/form-data', [BaptismChurchListController::class, 'formData']);
                Route::post('/baptism-church-list/store', [BaptismChurchListController::class, 'store']);
                Route::post('/baptism-church-list/archive', [BaptismChurchListController::class, 'archive']);
                Route::post('/baptism-church-list/delete', [BaptismChurchListController::class, 'delete']);

                // ── Application Status Master ──────────────────────
                Route::post('/application-status/index', [ApplicationStatusMasterController::class, 'index']);

                // ── Form Option Master (Teacher School Mapping) ─────────────────────────────
                Route::post('/form-option-master/index', [FormOptionMasterController::class, 'index']);
                Route::post('/form-option-master/form-data', [FormOptionMasterController::class, 'formData']);
                Route::post('/form-option-master/store', [FormOptionMasterController::class, 'store']);
                Route::post('/form-option-master/show', [FormOptionMasterController::class, 'show']);
                Route::post('/form-option-master/archive', [FormOptionMasterController::class, 'archive']);
                Route::post('/form-option-master/delete', [FormOptionMasterController::class, 'delete']);
            });

            // ── Child Registration ────────────────────────────────
            Route::post('/child/index', [ChildController::class, 'index'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/show', [ChildController::class, 'show'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/form-data', [ChildController::class, 'formData'])
                ->middleware('menu.permission:menu_pages_students_list');
            Route::post('/child/check-duplicate', [ChildController::class, 'checkDuplicate'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/store', [ChildController::class, 'store'])
                ->middleware('menu.permission:menu_pages_students_list,create_new');
            Route::post('/child/update', [ChildController::class, 'update'])
                ->middleware('menu.permission:menu_pages_students_list,edit');
            Route::post('/child/snapshot', [ChildController::class, 'snapshot'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/retry-sync', [ChildController::class, 'retrySync'])
                ->middleware('menu.permission:menu_pages_students_list,edit');
            Route::post('/child/audit-log/index', [ChildController::class, 'auditLog'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/duplicate-entries', [ChildController::class, 'duplicateEntries'])
                ->middleware('menu.permission:menu_pages_students_list,view');
            Route::post('/child/archived', [ChildController::class, 'archived'])
                ->middleware('menu.permission:menu_pages_students_list,view');

            // ── Destructive Child Actions ──
            Route::middleware(['user.type:Administrator'])->group(function () {
               // Route::post('/child/delete', [ChildController::class, 'delete']);
                Route::post('/child/merge-duplicates', [ChildController::class, 'mergeDuplicates'])
                    ->middleware('menu.permission:menu_pages_students_list,edit');
                Route::post('/child/restore', [ChildController::class, 'restore'])
                    ->middleware('menu.permission:menu_pages_students_list,edit');
            });

            // ── Child Payment List ───────────────────────────────
            Route::post('/child/payment-list/index', [ChildPaymentListController::class, 'index']);
            Route::post('/child/payment-list/form-data', [ChildPaymentListController::class, 'formData']);
            Route::post('/child/payment-list/export', [ChildPaymentListController::class, 'export']);

            // ── Teacher Tray ──────────────────────────────────────
            Route::post('/child/teacher-tray/index', [TeacherTrayController::class, 'index']);
            Route::post('/child/teacher-tray/form-data', [TeacherTrayController::class, 'formData']);
            Route::post('/child/teacher-tray/bulk-email', [TeacherTrayController::class, 'sendBulkEmail']);
            Route::post('/child/teacher-tray/email-logs', [TeacherTrayController::class, 'emailLogs']);

            // ── Child Demographics ───────────────────────────────
            Route::post('/child/demographics/show', [ChildDemographicsController::class, 'show']);
            Route::post('/child/demographics/update', [ChildDemographicsController::class, 'update']);
            Route::post('/child/demographics/audit-log/index', [ChildDemographicsController::class, 'auditLog']);

            // ── Child Notes ──────────────────────────────────────
            Route::post('/child/note/index', [ChildNoteController::class, 'index']);
            Route::post('/child/note/form-data', [ChildNoteController::class, 'formData']);
            Route::post('/child/note/store', [ChildNoteController::class, 'store']);
            Route::post('/child/note/delete', [ChildNoteController::class, 'delete']);
            Route::post('/child/note/audit-log/index', [ChildNoteController::class, 'auditLog']);

            // ── Child Attachments ────────────────────────────────
            Route::post('/child/attachment/index', [ChildAttachmentController::class, 'index']);
            Route::post('/child/attachment/form-data', [ChildAttachmentController::class, 'formData']);
            Route::post('/child/attachment/store', [ChildAttachmentController::class, 'store']);
            Route::post('/child/attachment/download', [ChildAttachmentController::class, 'download']);
            Route::post('/child/attachment/archive', [ChildAttachmentController::class, 'archive']);
            Route::post('/child/attachment/delete', [ChildAttachmentController::class, 'delete']);
            Route::post('/child/attachment/audit-log/index', [ChildAttachmentController::class, 'auditLog']);

            // ── Child Receipts ───────────────────────────────────
            Route::post('/child/receipt/index', [ChildReceiptController::class, 'index']);
            Route::post('/child/receipt/form-data', [ChildReceiptController::class, 'formData']);
            Route::post('/child/receipt/audit-log/index', [ChildReceiptController::class, 'auditLog']);

            // ── Child Refunds ────────────────────────────────────
            Route::post('/child/refund/index', [ChildRefundController::class, 'index']);
            Route::post('/child/refund/form-data', [ChildRefundController::class, 'formData']);

            // ── Financial Writes ──
            Route::middleware(['user.type:Administrator'])->group(function () {
                Route::post('/child/receipt/store', [ChildReceiptController::class, 'store']);
                Route::post('/child/receipt/delete', [ChildReceiptController::class, 'delete']);
                Route::post('/child/fee-waiver', [ChildReceiptController::class, 'store']);
                Route::post('/child/refund/store', [ChildRefundController::class, 'store']);
                Route::post('/child/refund/delete', [ChildRefundController::class, 'delete']);
            });

            // ── Child Email Logs ─────────────────────────────────
            Route::post('/child/email-log/index', [ChildEmailLogController::class, 'index']);
            Route::post('/child/email-log/form-data', [ChildEmailLogController::class, 'formData']);
            Route::post('/child/email-log/store', [ChildEmailLogController::class, 'store']);
            Route::post('/child/email-log/action', [ChildEmailLogController::class, 'action']);
            Route::post('/child/email-log/delete', [ChildEmailLogController::class, 'delete']);
            Route::post('/child/email-log/audit-log/index', [ChildEmailLogController::class, 'auditLog']);
            Route::match(['get', 'post'], '/child/email-log/attachment/download', [ChildEmailLogController::class, 'downloadAttachment']);

            // ── Unified Mail Send ─────────────────────────────────
            Route::post('/mail/send', [MailController::class, 'send']);
            Route::post('/email/send', [MailController::class, 'send']);

            // ── Child PDF ────────────────────────────────────────
            Route::match(['get', 'post'], '/child/{id}/pdf', [ChildPdfController::class, 'generatePdf']);
            Route::post('/child/{id}/pdf/info', [ChildPdfController::class, 'getPdfInfo']);

            // ── Receipt PDF ──────────────────────────────────────
            Route::match(['get', 'post'], '/receipt/{uuid}/pdf', [ReceiptPdfController::class, 'generatePdf']);

            // ── PDF Generation Status ────────────────────────────
            Route::post('/pdf/status', [PdfStatusController::class, 'checkStatus']);

            // ── Submitted List / Tray  ───
            Route::middleware(['user.type:Administrator'])->group(function () {
                Route::post('/submitted-list/index', [SubmittedListController::class, 'index'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/waiting-list', [SubmittedListController::class, 'waitingList'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/unpaid-list', [SubmittedListController::class, 'unpaidList'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/export', [SubmittedListController::class, 'export'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/show', [SubmittedListController::class, 'show'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/store', [SubmittedListController::class, 'store'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
                Route::post('/submitted-list/action', [SubmittedListController::class, 'action'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
                Route::post('/submitted-list/bulk-archive', [SubmittedListController::class, 'bulkArchive'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
                Route::post('/submitted-list/delete', [SubmittedListController::class, 'delete'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
                Route::post('/submitted-list/form-data', [SubmittedListController::class, 'formData'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/audit-log/index', [SubmittedListController::class, 'auditLog'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/certificate-review', [SubmittedListController::class, 'certificateReview'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/update-certificate', [SubmittedListController::class, 'updateCertificate'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
                Route::match(['get', 'post'], '/submitted-list/certificate/download', [SubmittedListController::class, 'downloadCertificate'])
                    ->middleware('menu.permission:menu_pages_admission_tray,view');
                Route::post('/submitted-list/update-sacrament', [SubmittedListController::class, 'updateSacrament'])
                    ->middleware('menu.permission:menu_pages_admission_tray');
            });

            // ── Child Export Reports ────────────────────────────────────
            Route::post('/child-report/export', [ChildReportController::class, 'childExportReport']);
            Route::post('/child-report/export-report/form-data', [ChildReportController::class, 'childExportReportFormData']);
            Route::post('/child-report/export-report', [ChildReportController::class, 'childExportReportView']);
            Route::post('/child-report/name-list', [ChildReportController::class, 'childNameList']);
            Route::post('/child-report/name-list-view', [ChildReportController::class, 'childNameListView']);
            // ── Additional Dashboard Reports ────────────────────────────────────
            Route::post('/child-report/totals-by-year', [ChildReportController::class, 'childTotalsReport']);
            Route::post('/child-report/totals-by-year-view', [ChildReportController::class, 'childTotalsReportView']);
            Route::post('/child-report/export-count', [ChildReportController::class, 'childExportReportCount']);
            Route::post('/child-report/name-list-count', [ChildReportController::class, 'childNameListCount']);
            // ── Teacher Class Report ────────────────────────────────────
            Route::post('/child-report/teacher-class-report/form-data', [ChildReportController::class, 'teacherClassReportFormData']);
            Route::post('/child-report/teacher-class-report', [ChildReportController::class, 'teacherClassReport']);
            Route::post('/child-report/teacher-class-report/export', [ChildReportController::class, 'teacherClassReportExport']);
            Route::post('/child-report/teacher-class-report/email', [ChildReportController::class, 'teacherClassReportEmail']);

            // ── School Class Report ─────────────────────────────────────
            Route::post('/child-report/school-class-report/form-data', [ChildReportController::class, 'schoolClassReportFormData']);
            Route::post('/child-report/school-class-report', [ChildReportController::class, 'schoolClassReport']);
            Route::post('/child-report/school-class-report/export', [ChildReportController::class, 'schoolClassReportExport']);

            // ── External Form (Admin) ────────────────────────────
            Route::post('/external-form/generate-link', [AdminExternalFormController::class, 'generateLink']);
            Route::post('/external-form/send-link', [AdminExternalFormController::class, 'sendLink']);
            Route::post('/external-form/config', [AdminExternalFormController::class, 'config']);
            Route::post('/external-form/store', [AdminExternalFormController::class, 'store']);
            Route::post('/external-form/audit-log', [AdminExternalFormController::class, 'auditLog']);

            // ── Enrolment Form ───────────────────────────────────
            Route::post('/enrolment-form/index', [EnrolmentFormController::class, 'index'])
                ->middleware('menu.permission:menu_pages_enrolment_forms,view');
            Route::post('/enrolment-form/form-data', [EnrolmentFormController::class, 'formData'])
                ->middleware('menu.permission:menu_pages_enrolment_forms,view');
            Route::post('/enrolment-form/send', [EnrolmentFormController::class, 'send'])
                ->middleware('menu.permission:menu_pages_enrolment_forms,send');
            Route::post('/enrolment-form/child-forms', [EnrolmentFormController::class, 'childForms'])
                ->middleware('menu.permission:menu_pages_enrolment_forms,view');
            Route::post('/enrolment-form/form-options', [EnrolmentFormController::class, 'formOptions'])
                ->middleware('menu.permission:menu_pages_enrolment_forms,view');
        });
    });

    // ── External Form (Public) ──────────────────────────────────
    Route::prefix('external')->middleware('throttle:public-api')->group(function () {
        Route::post('/token', [ApplicationController::class, 'getExternalToken']);
        Route::post('/child-info', [ApplicationController::class, 'childInfo']);

        // ── Email Verification Rate Limit ─────────────────────────
        Route::middleware('throttle:verify-email')->group(function () {
            Route::post('/verify-email', [ApplicationController::class, 'verifyExternalEmail']);
        });
    });

    // ── External Form (Protected - JWT Auth) ────────────────────
    Route::prefix('external/form')->middleware(['auth.external', 'throttle:public-api'])->group(function () {
        Route::post('/data', [ExternalFormController::class, 'formData']);
        Route::post('/store', [ExternalFormController::class, 'store']);
    });
};

// Direct routes (e.g. /api/...)
$registerApiRoutes('');

// V1 aliased routes for frontend (e.g. /api/v1/...)
Route::prefix('v1')->group(function () use ($registerApiRoutes) {
    $registerApiRoutes('v1.');
});
