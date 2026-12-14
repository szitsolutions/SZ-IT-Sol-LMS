<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TrainerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Student\ProgressController;
use App\Http\Controllers\Student\FinalResultController as StudentFinalResultController;
use App\Http\Controllers\Trainer\QuizController;
use App\Http\Controllers\Trainer\StudentController as TrainerStudentController;
use App\Http\Controllers\Admin\BatchController;
use App\Http\Controllers\Admin\CertificateController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\FeeController;
use App\Http\Controllers\Admin\FinalResultController as AdminFinalResultController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Student\PortalController;
use App\Http\Controllers\Trainer\AnnouncementController as TrainerAnnouncementController;
use App\Http\Controllers\Trainer\AssignmentController;
use App\Http\Controllers\Trainer\AttendanceController;
use App\Http\Controllers\Trainer\LearningResourceController;
use App\Http\Controllers\Trainer\FinalResultController as TrainerFinalResultController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('throttle:5,1');
Route::get('/certificates/verify', [CertificateController::class, 'verify']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);
    Route::get('/user', fn (Request $request) => response()->json([
        'data' => [
            'id' => $request->user()->id,
            'name' => $request->user()->name,
            'email' => $request->user()->email,
            'role' => $request->user()->role,
        ],
    ]));
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:6,1');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin']);
        Route::get('/students', [DashboardController::class, 'students']);
        Route::get('/trainers', [DashboardController::class, 'trainers']);
        Route::get('/courses', [DashboardController::class, 'courses']);
        Route::apiResource('/manage/students', StudentController::class)->parameters(['students' => 'student']);
        Route::post('/manage/students/{student}/reset-password', [StudentController::class, 'resetPassword']);
        Route::apiResource('/manage/trainers', TrainerController::class)->parameters(['trainers' => 'trainer']);
        Route::post('/manage/trainers/{trainer}/reset-password', [TrainerController::class, 'resetPassword']);
        Route::apiResource('/manage/categories', CategoryController::class)->except('show')->parameters(['categories' => 'category']);
        Route::get('/reports/overview', [ReportController::class, 'overview']);
        Route::get('/reports/export/{type}', [ReportController::class, 'export']);
        Route::get('/settings', [SettingController::class, 'index']);
        Route::put('/settings', [SettingController::class, 'update']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/final-results/pending-count', [AdminFinalResultController::class, 'pendingCount']);
        Route::get('/final-results', [AdminFinalResultController::class, 'index']);
        Route::post('/final-results/{finalResult}/approve', [AdminFinalResultController::class, 'approve']);
        Route::post('/final-results/{finalResult}/reject', [AdminFinalResultController::class, 'reject']);
        Route::apiResource('/manage/courses', CourseController::class)->parameters(['courses' => 'course']);
        Route::apiResource('/manage/batches', BatchController::class)->parameters(['batches' => 'batch']);
        Route::apiResource('/manage/enrollments', EnrollmentController::class)->parameters(['enrollments' => 'enrollment']);
        Route::apiResource('/manage/fees', FeeController::class)->parameters(['fees' => 'fee']);
        Route::post('/manage/fees/{fee}/payments', [FeeController::class, 'addPayment']);
        Route::apiResource('/manage/certificates', CertificateController::class)->parameters(['certificates' => 'certificate']);
        Route::apiResource('/manage/announcements', AnnouncementController::class)->parameters(['announcements' => 'announcement']);
    });

    Route::prefix('trainer')->middleware('role:trainer')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'trainer']);
        Route::apiResource('/resources', LearningResourceController::class)
            ->parameters(['resources' => 'learningResource']);
        Route::apiResource('/attendance', AttendanceController::class);
        Route::apiResource('/assignments', AssignmentController::class);
        Route::post('/submissions/{submission}/grade', [AssignmentController::class, 'gradeSubmission']);
        Route::get('/students', [TrainerStudentController::class, 'index']);
        Route::get('/final-results', [TrainerFinalResultController::class, 'index']);
        Route::post('/final-results', [TrainerFinalResultController::class, 'store']);
        Route::put('/final-results/{finalResult}', [TrainerFinalResultController::class, 'update']);
        Route::post('/final-results/submit-all', [TrainerFinalResultController::class, 'submitAll']);
        Route::apiResource('/quizzes', QuizController::class);
        Route::post('/quizzes/{quiz}/questions', [QuizController::class, 'storeQuestion']);
        Route::put('/questions/{question}', [QuizController::class, 'updateQuestion']);
        Route::delete('/questions/{question}', [QuizController::class, 'destroyQuestion']);
        Route::get('/quizzes/{quiz}/results', [QuizController::class, 'results']);
        Route::get('/announcements', [TrainerAnnouncementController::class, 'index']);
        Route::post('/announcements', [TrainerAnnouncementController::class, 'store']);
    });
    Route::prefix('student')->middleware('role:student')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'student']);
        Route::get('/resources', [ProgressController::class, 'resources']);
        Route::post('/resources/{learningResource}/complete', [ProgressController::class, 'complete']);
        Route::delete('/resources/{learningResource}/complete', [ProgressController::class, 'uncomplete']);
        Route::get('/results', [ProgressController::class, 'results']);
        Route::get('/final-results', [StudentFinalResultController::class, 'index']);
        Route::get('/assignments', [PortalController::class, 'assignments']);
        Route::post('/assignments/{assignment}/submit', [PortalController::class, 'submitAssignment']);
        Route::get('/attendance', [PortalController::class, 'attendance']);
        Route::get('/quizzes', [PortalController::class, 'quizzes']);
        Route::post('/quizzes/{quiz}/start', [PortalController::class, 'startQuiz']);
        Route::post('/quiz-attempts/{attempt}/submit', [PortalController::class, 'submitQuiz']);
        Route::get('/announcements', [PortalController::class, 'announcements']);
        Route::get('/certificates', [PortalController::class, 'certificates']);
    });
});
