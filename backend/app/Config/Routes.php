<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Archie Learn routes. Every route is explicit (auto-routing is off in Config\Routing).
 * Contract: docs/API.md.
 *
 * Filters: `api-auth` (Shield access token), `role:<roles>` (profiles.role),
 * `throttle:<bucket>` (per-IP, Config\Archie::$throttle). CORS is applied to api/* in Config\Filters.
 *
 * @var RouteCollection $routes
 */
// API-only backend: there is no web page at `/`; unknown routes (including `/`) answer
// with the JSON 404 error shape.
$routes->set404Override('App\Controllers\Api\ErrorController::notFound');

// CORS preflight: answered by the cors filter (204) before any auth filter can run.
$routes->options('api/(:any)', static function (): void {
});

$routes->group('api/v1', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    $routes->get('health', 'HealthController::index');

    // Public, throttled per IP
    $routes->post('auth/register', 'AuthController::register', ['filter' => 'throttle:auth']);
    $routes->post('auth/login', 'AuthController::login', ['filter' => 'throttle:auth']);
    $routes->post('auth/password/forgot', 'PasswordController::forgot', ['filter' => 'throttle:auth']);
    $routes->post('auth/password/reset', 'PasswordController::reset', ['filter' => 'throttle:auth']);
    $routes->post('applications', 'ApplicationController::create', ['filter' => 'throttle:applications']);

    // Any signed-in user
    $routes->group('', ['filter' => 'api-auth'], static function (RouteCollection $routes): void {
        $routes->post('auth/logout', 'AuthController::logout');
        $routes->get('me', 'MeController::profile');
        $routes->put('me/profile', 'MeController::updateProfile');
        $routes->put('me/password', 'PasswordController::change');
        $routes->post('feedback', 'FeedbackController::create');
    });

    // Students
    $routes->group('', ['filter' => ['api-auth', 'role:student']], static function (RouteCollection $routes): void {
        $routes->post('chat/messages', 'ChatController::send');
        $routes->get('chat/sessions/(:num)/messages', 'ChatController::messages/$1');
        $routes->get('practice/questions', 'PracticeController::questions');
        $routes->post('practice/answers', 'PracticeController::answer');
        $routes->post('lessons/views', 'LearningController::lessonView');
        $routes->get('progress', 'LearningController::progress');
        $routes->get('buddy', 'LearningController::buddy');
        $routes->put('buddy', 'LearningController::saveBuddy');
        $routes->post('link-codes', 'LinkController::createCode');
        $routes->get('me/classes', 'MeController::classes');
        $routes->delete('me/classes/(:num)', 'MeController::leaveClass/$1');
    });
    $routes->post('classes/join', 'ClassController::join', ['filter' => ['throttle:linking', 'api-auth', 'role:student']]);

    // Parents
    $routes->post('parent/links', 'LinkController::link', ['filter' => ['throttle:linking', 'api-auth', 'role:parent']]);
    $routes->group('parent', ['filter' => ['api-auth', 'role:parent']], static function (RouteCollection $routes): void {
        $routes->get('students', 'LinkController::students');
        $routes->get('students/(:num)/activity', 'LinkController::activity/$1');
    });

    // Teachers
    $routes->group('teacher', ['filter' => ['api-auth', 'role:teacher']], static function (RouteCollection $routes): void {
        $routes->get('classes', 'ClassController::index');
        $routes->post('classes', 'ClassController::create');
        $routes->delete('classes/(:num)', 'ClassController::delete/$1');
        $routes->get('classes/(:num)/activity', 'ClassController::activity/$1');
        $routes->delete('classes/(:num)/students/(:num)', 'ClassController::removeStudent/$1/$2');
    });

    // Admins (promoted only via `php spark archie:make-admin`)
    $routes->group('admin', ['filter' => ['api-auth', 'role:admin']], static function (RouteCollection $routes): void {
        $routes->get('overview', 'AdminController::overview');
        $routes->get('sessions/(:num)/messages', 'AdminController::sessionMessages/$1');
        $routes->put('applications/(:num)', 'AdminController::decideApplication/$1');
    });

    // ── Archie Learn Primary (Grades 1-7; Grade 3 pilot). Contract: docs/primary/API.md ──
    $routes->group('primary', ['namespace' => 'App\Controllers\Api\Primary'], static function (RouteCollection $routes): void {
        // Guardians (existing `parent` role, admin-approved adult accounts)
        $routes->post('guardian/learners/(:num)/classes', 'GuardianController::joinClass/$1', ['filter' => ['throttle:linking', 'api-auth', 'role:parent']]);
        $routes->group('guardian', ['filter' => ['api-auth', 'role:parent']], static function (RouteCollection $routes): void {
            $routes->get('consent-notice', 'GuardianController::consentNotice');
            $routes->get('learners', 'GuardianController::index');
            $routes->post('learners', 'GuardianController::create');
            $routes->get('learners/(:num)', 'GuardianController::show/$1');
            $routes->put('learners/(:num)', 'GuardianController::update/$1');
            $routes->delete('learners/(:num)', 'GuardianController::delete/$1');
            $routes->post('learners/(:num)/consent/withdraw', 'GuardianController::withdrawConsent/$1');
            $routes->post('learners/(:num)/consent/grant', 'GuardianController::grantConsent/$1');
            $routes->post('learners/(:num)/sessions', 'GuardianController::startSession/$1');
            $routes->delete('learners/(:num)/sessions', 'GuardianController::revokeSessions/$1');
            $routes->get('learners/(:num)/activity', 'GuardianController::activity/$1');
            $routes->get('learners/(:num)/export', 'GuardianController::export/$1');
            $routes->get('learners/(:num)/access-log', 'GuardianController::accessLog/$1');
            $routes->delete('learners/(:num)/classes/(:num)', 'GuardianController::leaveClass/$1/$2');
        });

        // Children: their own device session only (never a Shield token, never an id in the URL)
        $routes->group('learner', ['filter' => 'learner-auth'], static function (RouteCollection $routes): void {
            $routes->get('me', 'LearnerController::me');
            $routes->get('catalog', 'LearnerController::catalog');
            $routes->get('lessons/(:segment)', 'LearnerController::lesson/$1');
            $routes->post('sync', 'LearnerController::sync');
            $routes->put('settings', 'LearnerController::settings');
            $routes->post('signout', 'LearnerController::signOut');
        });

        // Teachers
        $routes->group('teacher', ['filter' => ['api-auth', 'role:teacher']], static function (RouteCollection $routes): void {
            $routes->get('classes', 'TeacherController::index');
            $routes->post('classes', 'TeacherController::create');
            $routes->get('classes/(:num)', 'TeacherController::show/$1');
            $routes->delete('classes/(:num)', 'TeacherController::delete/$1');
            $routes->get('classes/(:num)/learners/(:num)', 'TeacherController::learner/$1/$2');
            $routes->delete('classes/(:num)/learners/(:num)', 'TeacherController::removeLearner/$1/$2');
        });

        // Educator-facing content map (objectives, CAPS reference, review status; no answers)
        $routes->get('content', 'ContentController::index', ['filter' => ['api-auth', 'role:parent,teacher,admin']]);

        // Admins: counts, content status and access trail only
        $routes->get('admin/overview', 'AdminController::overview', ['filter' => ['api-auth', 'role:admin']]);
    });
});
