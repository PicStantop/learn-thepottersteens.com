<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'CourseController::index');

// Public / Marketplace Browse & Course Detail
$routes->get('courses', 'CourseController::index');
$routes->get('courses/(:segment)/thumbnail', 'TutorCourseController::thumbnail/$1');
$routes->get('courses/(:segment)', 'CourseController::show/$1');

// Authentication & Account Recovery
$routes->get('login', 'AuthController::loginForm');
$routes->post('login', 'AuthController::loginSubmit', ['filter' => 'throttle:login,5,30']);
$routes->post('logout', 'AuthController::logout');

$routes->get('signup', 'AuthController::signupForm');
$routes->post('signup', 'AuthController::signupSubmit', ['filter' => 'throttle:signup,5,60']);
$routes->get('verify-email/(:segment)', 'AuthController::verifyEmail/$1');
$routes->post('resend-verification', 'AuthController::resendVerification', ['filter' => ['auth', 'throttle:resend,3,60']]);

$routes->get('forgot-password', 'AuthController::forgotPasswordForm');
$routes->post('forgot-password', 'AuthController::forgotPasswordSubmit', ['filter' => 'throttle:forgot,5,60']);
$routes->get('reset-password/(:segment)', 'AuthController::resetPasswordForm/$1');
$routes->post('reset-password', 'AuthController::resetPasswordSubmit', ['filter' => 'throttle:reset,5,60']);

// Webhooks (CSRF-exempt via Filters::$globals['before']['csrf']['except'])
$routes->post('webhooks/paystack', 'WebhookController::paystack');
$routes->post('webhooks/bunny', 'WebhookController::bunny');

// Payment Callback
$routes->get('payments/callback', 'PaymentController::callback');

// Watch Page (AccessService handles auth + preview/enrollment gating)
$routes->get('watch/(:segment)', 'WatchController::show/$1');

// Authenticated Learner Routes
$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('dashboard', 'DashboardController::learner');
    $routes->post('courses/(:segment)/enrol', 'EnrollmentController::freeEnrol/$1');
    $routes->post('lessons/(:segment)/progress', 'ProgressController::update/$1', ['filter' => 'throttle:progress,30,60']);

    // Assignments
    $routes->get('courses/(:segment)/assignments', 'AssignmentController::index/$1');
    $routes->post('assignments/(:num)/submit', 'AssignmentController::submit/$1');
    $routes->get('submissions/(:num)/download', 'AssignmentController::download/$1');

    // Checkout & Receipts
    $routes->post('courses/(:segment)/coupon/validate', 'PaymentController::validateCoupon/$1');
    $routes->post('courses/(:segment)/checkout', 'PaymentController::checkout/$1');
    $routes->get('payments/receipt/(:segment)', 'PaymentController::receipt/$1');

    // Discussions & Reports
    $routes->get('courses/(:segment)/discussions', 'DiscussionController::index/$1');
    $routes->post('courses/(:segment)/discussions', 'DiscussionController::post/$1', ['filter' => 'throttle:discussion,5,60']);
    $routes->post('discussions/(:num)/pin', 'DiscussionController::togglePin/$1');
    $routes->post('discussions/(:num)/hide', 'DiscussionController::toggleHide/$1');
    $routes->post('reports', 'ReportController::create', ['filter' => 'throttle:report,10,60']);

    $routes->post('account/guardian-consent', 'AuthController::saveGuardianConsent');
    $routes->get('tutor/apply', 'TutorApplicationController::index');
    $routes->post('tutor/apply', 'TutorApplicationController::submit');
});

// Approved Tutor Routes
$routes->group('tutor', ['filter' => ['auth', 'tutor']], static function ($routes) {
    $routes->get('/', 'TutorDashboardController::index');

    // Course CRUD & Roster
    $routes->get('courses/create', 'TutorCourseController::create');
    $routes->post('courses', 'TutorCourseController::store');
    $routes->get('courses/(:segment)/edit', 'TutorCourseController::edit/$1');
    $routes->post('courses/(:segment)/update', 'TutorCourseController::update/$1');
    $routes->post('courses/(:segment)/submit-review', 'TutorCourseController::submitReview/$1');
    $routes->get('courses/(:segment)/roster', 'TutorCourseController::roster/$1');

    // Lessons & Bunny TUS Upload
    $routes->get('courses/(:segment)/lessons', 'TutorLessonController::index/$1');
    $routes->post('courses/(:segment)/lessons', 'TutorLessonController::store/$1');
    $routes->post('courses/(:segment)/lessons/reorder', 'TutorLessonController::reorder/$1');
    $routes->post('courses/(:segment)/lessons/(:num)/update', 'TutorLessonController::update/$1/$2');
    $routes->post('courses/(:segment)/lessons/(:num)/toggle-publish', 'TutorLessonController::togglePublish/$1/$2');
    $routes->post('courses/(:segment)/lessons/(:num)/toggle-preview', 'TutorLessonController::togglePreview/$1/$2');
    $routes->post('courses/(:segment)/lessons/(:num)/delete', 'TutorLessonController::delete/$1/$2');
    $routes->post('courses/(:segment)/lessons/(:num)/upload-url', 'TutorUploadController::uploadUrl/$1/$2');

    // Assignments & Grading
    $routes->get('courses/(:segment)/assignments', 'TutorAssignmentController::index/$1');
    $routes->post('courses/(:segment)/assignments', 'TutorAssignmentController::store/$1');
    $routes->post('courses/(:segment)/assignments/(:num)/update', 'TutorAssignmentController::update/$1/$2');
    $routes->get('assignments/(:num)/submissions', 'TutorAssignmentController::submissions/$1');
    $routes->post('submissions/(:num)/grade', 'AssignmentController::grade/$1');

    // Announcements
    $routes->get('courses/(:segment)/announcements', 'TutorAnnouncementController::index/$1');
    $routes->post('courses/(:segment)/announcements', 'TutorAnnouncementController::store/$1');

    // Coupons & Earnings
    $routes->get('coupons', 'TutorCouponController::index');
    $routes->post('coupons', 'TutorCouponController::store');
    $routes->post('coupons/(:num)/toggle', 'TutorCouponController::toggle/$1');
    $routes->get('earnings', 'TutorCouponController::earnings');
});

// Admin & Superadmin Routes
$routes->group('admin', ['filter' => ['auth', 'admin']], static function ($routes) {
    $routes->get('/', 'DashboardController::admin');
    $routes->get('reports', 'AdminReportController::index');
    $routes->post('reports/(:num)/hide', 'AdminReportController::hideTarget/$1');
    $routes->post('reports/(:num)/unhide', 'AdminReportController::unhideTarget/$1');
    $routes->post('reports/(:num)/resolve', 'AdminReportController::resolve/$1');

    $routes->get('payments', 'AdminPaymentController::index');
    $routes->get('payments/review', 'AdminPaymentController::review');
    $routes->post('payments/(:num)/review-resolve', 'AdminPaymentController::reviewResolve/$1');
    $routes->post('payments/(:num)/refund', 'AdminPaymentController::refund/$1');

    // Tutor Review
    $routes->get('tutors', 'AdminTutorController::index');
    $routes->post('tutors/(:num)/approve', 'AdminTutorController::approve/$1');
    $routes->post('tutors/(:num)/reject', 'AdminTutorController::reject/$1');
    $routes->post('tutors/(:num)/suspend', 'AdminTutorController::suspend/$1');
    $routes->post('tutors/(:num)/reinstate', 'AdminTutorController::reinstate/$1');

    // Course Review
    $routes->get('courses/review', 'AdminCourseController::review');
    $routes->get('courses/(:num)/preview', 'AdminCourseController::preview/$1');
    $routes->post('courses/(:num)/approve', 'AdminCourseController::approve/$1');
    $routes->post('courses/(:num)/reject', 'AdminCourseController::reject/$1');
    $routes->post('courses/(:num)/unpublish', 'AdminCourseController::unpublish/$1');
    $routes->post('lessons/(:num)/approve', 'AdminCourseController::approveLesson/$1');

    // Payouts
    $routes->get('payouts', 'AdminPayoutController::index');
    $routes->post('payouts/mark-paid', 'AdminPayoutController::markPaid');
    $routes->get('payouts/export', 'AdminPayoutController::exportCsv');

    // Learners & Platform Coupons
    $routes->get('learners', 'AdminLearnerController::index');
    $routes->post('learners/(:num)/toggle-active', 'AdminLearnerController::toggleActive/$1');
    $routes->get('coupons', 'AdminLearnerController::coupons');
    $routes->post('coupons', 'AdminLearnerController::storeCoupon');
    $routes->post('coupons/(:num)/toggle', 'AdminLearnerController::toggleCoupon/$1');
});
