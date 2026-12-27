<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Controllers\Admin\EscrowController as AdminEscrowController;
use App\Controllers\Admin\SystemController as AdminSystemController;
use App\Controllers\Admin\TenderController as AdminTenderController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\Admin\VerificationController as AdminVerificationController;
use App\Controllers\Auth\EmailVerificationController;
use App\Controllers\Auth\GoogleAuthController;
use App\Controllers\Auth\LoginController;
use App\Controllers\Auth\PasswordResetController;
use App\Controllers\Auth\RegisterController;
use App\Controllers\Client\BidComparisonController;
use App\Controllers\Client\BookingController as ClientBookingController;
use App\Controllers\Client\DashboardController as ClientDashboardController;
use App\Controllers\Client\PaymentController as ClientPaymentController;
use App\Controllers\Client\ProjectController as ClientProjectController;
use App\Controllers\Contractor\BidController as ContractorBidController;
use App\Controllers\Contractor\DashboardController as ContractorDashboardController;
use App\Controllers\Contractor\PaymentController as ContractorPaymentController;
use App\Controllers\Contractor\PortfolioController as ContractorPortfolioController;
use App\Controllers\Contractor\ProfileController as ContractorProfileController;
use App\Controllers\Contractor\ProjectController as ContractorProjectController;
use App\Controllers\DashboardController;
use App\Controllers\LocaleController;
use App\Controllers\NotificationCenterController;
use App\Controllers\ProjectRoomController;
use App\Controllers\PublicSite\CalculatorController;
use App\Controllers\PublicSite\ContractorCatalogController;
use App\Controllers\PublicSite\HomeController;
use App\Controllers\PublicSite\LegalPagesController;
use App\Controllers\PublicSite\StorageController;
use App\Controllers\PublicSite\TenderCatalogController;
use App\Controllers\PublicSite\TransparencyController;
use Core\Router;

$router = Router::getInstance();

// === HALAMAN PUBLIK ===
$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/tender', [TenderCatalogController::class, 'index'], 'public.tenders.index');
$router->get('/tender/{tender}', [TenderCatalogController::class, 'show'], 'public.tenders.show');
$router->get('/kontraktor', [ContractorCatalogController::class, 'index'], 'public.contractors.index');
$router->get('/kalkulator', [CalculatorController::class, 'index'], 'public.calculator');
$router->get('/transparansi', [TransparencyController::class, 'index'], 'public.transparency');
$router->get('/ketentuan-penggunaan', [LegalPagesController::class, 'terms'], 'public.terms');
$router->get('/kebijakan-privasi', [LegalPagesController::class, 'privacy'], 'public.privacy');
$router->get('/storage/{path:.+}', [StorageController::class, 'serve'], 'public.storage');
$router->get('/verifikasi-email/{token}', [EmailVerificationController::class, 'verify'], 'email.verify');
$router->post('/locale', [LocaleController::class, 'update'], 'locale.update');

// === AUTENTIKASI (GUEST) ===
$router->group(['middleware' => ['guest']], static function (Router $r): void {
    $r->get('/login', [LoginController::class, 'create'], 'login');
    $r->post('/login', [LoginController::class, 'store'], 'login.store');
    $r->get('/login/otp', [LoginController::class, 'showOtpForm'], 'login.otp');
    $r->post('/login/otp', [LoginController::class, 'verifyOtp'], 'login.otp.verify');
    $r->post('/login/otp/kirim-ulang', [LoginController::class, 'resendOtp'], 'login.otp.resend');

    $r->get('/register', [RegisterController::class, 'create'], 'register');
    $r->post('/register', [RegisterController::class, 'store'], 'register.store');

    $r->get('/auth/google', [GoogleAuthController::class, 'redirect'], 'auth.google.redirect');
    $r->get('/auth/google/callback', [GoogleAuthController::class, 'callback'], 'auth.google.callback');
    $r->get('/auth/google/lengkapi', [GoogleAuthController::class, 'showCompleteForm'], 'auth.google.complete');
    $r->post('/auth/google/lengkapi', [GoogleAuthController::class, 'completeRegistration'], 'auth.google.complete.store');

    $r->get('/lupa-sandi', [PasswordResetController::class, 'showForgotForm'], 'password.request');
    $r->post('/lupa-sandi', [PasswordResetController::class, 'sendResetLink'], 'password.email');
    $r->get('/reset-sandi', [PasswordResetController::class, 'showResetFormClean'], 'password.reset.form');
    $r->get('/reset-sandi/{token}', [PasswordResetController::class, 'showResetForm'], 'password.reset');
    $r->post('/reset-sandi', [PasswordResetController::class, 'reset'], 'password.update');
});

// === AREA TERAUTENTIKASI & RBAC ===
$router->group(['middleware' => ['auth']], static function (Router $r): void {
    $r->post('/logout', [LoginController::class, 'destroy'], 'logout');
    $r->post('/verifikasi-email/kirim-ulang', [EmailVerificationController::class, 'resend'], 'email.resend');
    $r->post('/session/keepalive', static fn () => json_response(['ok' => true]), 'session.keepalive');

    $r->get('/notifikasi/terkini', [NotificationCenterController::class, 'feed'], 'notifications.feed');
    $r->post('/notifikasi/baca-semua', [NotificationCenterController::class, 'markAllRead'], 'notifications.read-all');
    $r->post('/notifikasi/{id}/baca', [NotificationCenterController::class, 'markRead'], 'notifications.read');

    $r->get('/dashboard', [DashboardController::class, 'index'], 'dashboard');
    $r->get('/akun', [AccountController::class, 'edit'], 'account.edit');
    $r->put('/akun', [AccountController::class, 'updateProfile'], 'account.update');
    $r->put('/akun/sandi', [AccountController::class, 'updatePassword'], 'account.password');
    $r->delete('/akun/perangkat/{device}', [AccountController::class, 'revokeDevice'], 'account.devices.revoke');
    $r->post('/akun/perangkat/keluar-semua', [AccountController::class, 'revokeOtherDevices'], 'account.devices.revoke-others');
    $r->get('/dokumen-legalitas/{document}/unduh', [AdminVerificationController::class, 'downloadDocument'], 'legal-documents.download');

    // Aanwijzing
    $r->post('/tender/{tender}/aanwijzing', [TenderCatalogController::class, 'askQuestion'], 'public.tenders.ask');
    $r->post('/tender/{tender}/aanwijzing/{question}/jawab', [TenderCatalogController::class, 'answerQuestion'], 'public.tenders.answer');

    // Unified Project Room (6 Tab)
    $r->group(['prefix' => 'proyek/{code}', 'name' => 'projects.'], static function (Router $p): void {
        $p->get('/', [ProjectRoomController::class, 'show'], 'room');
        $p->post('/sign', [ProjectRoomController::class, 'signContract'], 'sign');
        $p->post('/progres', [ProjectRoomController::class, 'storeProgress'], 'progress.store');
        $p->post('/progres/{report}/review', [ProjectRoomController::class, 'reviewProgress'], 'progress.review');
        $p->post('/milestone/{milestone}/setujui', [ProjectRoomController::class, 'approveMilestone'], 'milestones.approve');
        $p->post('/invoice/{invoice}/bayar', [ProjectRoomController::class, 'payInvoice'], 'invoices.pay');
        $p->post('/invoice/{invoice}/snap-token', [ProjectRoomController::class, 'createSnapToken'], 'invoices.snap');
        $p->post('/invoice/{invoice}/sync-midtrans', [ProjectRoomController::class, 'syncMidtransInvoice'], 'invoices.sync');
        $p->post('/addendum', [ProjectRoomController::class, 'storeAddendum'], 'addenda.store');
        $p->post('/addendum/{addendum}/respon', [ProjectRoomController::class, 'respondAddendum'], 'addenda.respond');
        $p->post('/bast', [ProjectRoomController::class, 'issueHandover'], 'handover');
        $p->post('/ulasan', [ProjectRoomController::class, 'storeReview'], 'reviews.store');
        $p->post('/vault', [ProjectRoomController::class, 'uploadDocument'], 'vault.store');
        $p->get('/vault/{document}/unduh', [ProjectRoomController::class, 'downloadDocument'], 'vault.download');
        $p->post('/pesan', [ProjectRoomController::class, 'storeMessage'], 'messages.store');
        $p->post('/sengketa', [ProjectRoomController::class, 'storeDispute'], 'disputes.store');
        $p->post('/sengketa/{dispute}/balas', [ProjectRoomController::class, 'replyDispute'], 'disputes.reply');
        $p->get('/cetak/{type}/{invoice?}', [ProjectRoomController::class, 'printDocument'], 'print');
    });

    // Modul Klien
    $r->group(['prefix' => 'klien', 'name' => 'klien.', 'middleware' => ['role:client']], static function (Router $c): void {
        $c->get('/dashboard', [ClientDashboardController::class, 'index'], 'dashboard');
        $c->get('/proyek', [ClientProjectController::class, 'index'], 'projects.index');
        $c->get('/proyek/buat', [ClientProjectController::class, 'create'], 'projects.create');
        $c->post('/proyek', [ClientProjectController::class, 'store'], 'projects.store');
        $c->get('/tender/{tender}/komparasi', [BidComparisonController::class, 'show'], 'tenders.compare');
        $c->post('/tender/{tender}/award/{bid}', [BidComparisonController::class, 'award'], 'tenders.award');
        $c->get('/penawaran-dokumen/{document}/unduh', [BidComparisonController::class, 'downloadRab'], 'bids.download-rab');
        $c->get('/booking', [ClientBookingController::class, 'index'], 'bookings.index');
        $c->post('/booking', [ClientBookingController::class, 'store'], 'bookings.store');
        $c->post('/booking/{booking}/setujui', [ClientBookingController::class, 'accept'], 'bookings.accept');
        $c->post('/booking/{booking}/batalkan', [ClientBookingController::class, 'cancel'], 'bookings.cancel');
        $c->get('/pembayaran', [ClientPaymentController::class, 'index'], 'payments.index');
    });

    // Modul Kontraktor
    $r->group(['prefix' => 'kontraktor', 'name' => 'kontraktor.', 'middleware' => ['role:contractor']], static function (Router $k): void {
        $k->get('/dashboard', [ContractorDashboardController::class, 'index'], 'dashboard');
        $k->get('/profil', [ContractorProfileController::class, 'edit'], 'profile.edit');
        $k->put('/profil', [ContractorProfileController::class, 'update'], 'profile.update');
        $k->post('/profil/dokumen', [ContractorProfileController::class, 'uploadDocument'], 'profile.documents.store');
        $k->get('/portofolio', [ContractorPortfolioController::class, 'index'], 'portfolio.index');
        $k->post('/portofolio', [ContractorPortfolioController::class, 'storePortfolio'], 'portfolio.store');
        $k->delete('/portofolio/{portfolio}', [ContractorPortfolioController::class, 'destroyPortfolio'], 'portfolio.destroy');
        $k->post('/jasa', [ContractorPortfolioController::class, 'storeService'], 'services.store');
        $k->delete('/jasa/{service}', [ContractorPortfolioController::class, 'destroyService'], 'services.destroy');
        $k->get('/penawaran', [ContractorBidController::class, 'index'], 'bids.index');
        $k->post('/tender/{tender}/bid', [ContractorBidController::class, 'store'], 'tenders.bid');
        $k->post('/penawaran/{bid}/tarik', [ContractorBidController::class, 'withdraw'], 'bids.withdraw');
        $k->get('/proyek', [ContractorProjectController::class, 'index'], 'projects.index');
        $k->post('/booking/{booking}/penawaran', [ContractorProjectController::class, 'quoteBooking'], 'bookings.quote');
        $k->post('/booking/{booking}/tolak', [ContractorProjectController::class, 'declineBooking'], 'bookings.decline');
        $k->post('/booking/{booking}/survei', [ContractorProjectController::class, 'updateSiteVisit'], 'bookings.site_visit');
        $k->get('/pembayaran', [ContractorPaymentController::class, 'index'], 'payments.index');
    });

    // Modul Admin
    $r->group(['prefix' => 'admin', 'name' => 'admin.', 'middleware' => ['role:admin']], static function (Router $a): void {
        $a->get('/dashboard', [AdminDashboardController::class, 'index'], 'dashboard');
        $a->get('/verifikasi', [AdminVerificationController::class, 'index'], 'verification.index');
        $a->post('/verifikasi/{contractor}', [AdminVerificationController::class, 'decide'], 'verification.decide');
        $a->get('/tender', [AdminTenderController::class, 'index'], 'tenders.index');
        $a->post('/tender/{tender}/setujui', [AdminTenderController::class, 'approve'], 'tenders.approve');
        $a->post('/tender/{tender}/tolak', [AdminTenderController::class, 'reject'], 'tenders.reject');
        $a->delete('/tender/{tender}', [AdminTenderController::class, 'destroy'], 'tenders.destroy');
        $a->get('/escrow', [AdminEscrowController::class, 'index'], 'escrow.index');
        $a->post('/escrow/milestone/{milestone}/cairkan', [AdminEscrowController::class, 'disburseMilestone'], 'escrow.disburse');
        $a->post('/escrow/addendum/{addendum}/cairkan', [AdminEscrowController::class, 'disburseAddendum'], 'escrow.disburse-addendum');
        $a->post('/escrow/retensi/{retention}/lepas', [AdminEscrowController::class, 'releaseRetention'], 'escrow.release-retention');
        $a->get('/sengketa', [AdminDisputeController::class, 'index'], 'disputes.index');
        $a->post('/sengketa/{dispute}/balas', [AdminDisputeController::class, 'reply'], 'disputes.reply');
        $a->post('/sengketa/{dispute}/selesaikan', [AdminDisputeController::class, 'resolve'], 'disputes.resolve');
        $a->get('/audit', [AdminSystemController::class, 'audit'], 'audit.index');
        $a->get('/pengaturan', [AdminSystemController::class, 'settings'], 'settings.index');
        $a->put('/pengaturan', [AdminSystemController::class, 'updateSettings'], 'settings.update');
        $a->get('/pengguna', [AdminUserController::class, 'index'], 'users.index');
        $a->post('/pengguna/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'], 'users.toggle');
    });
});

// Route wildcard profil publik kontraktor ditempatkan paling akhir
$router->get('/kontraktor/{slug}', [ContractorCatalogController::class, 'show'], 'public.contractors.show');
