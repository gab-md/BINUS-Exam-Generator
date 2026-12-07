<?php

use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\ExamImportController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\QuestionImageController;
use Illuminate\Support\Facades\Route;

// ---------- Guests ----------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.submit');
    Route::get('/forgot-password', [LoginController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [LoginController::class, 'resetPasswordInPage'])
        ->middleware('throttle:5,1')->name('password.email');
});

// ---------- Logged in, before the password has been changed ----------
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/change-password', [LoginController::class, 'showChangePassword'])->name('password.change.form');
    Route::post('/change-password', [LoginController::class, 'changePassword'])->name('password.change.update');
});

// ---------- The app ----------
Route::middleware(['auth', 'password.changed', 'pic'])->group(function () {
    // Default page per role: SCC -> exam generate, Deputy -> exam recheck, Lecturer -> documents
    Route::get('/', [PageController::class, 'home'])->name('home');

    // Documents (view/download for everyone; upload form is on the same page)
    Route::get('/documents', [PageController::class, 'documents'])->name('documents.index');
    Route::get('/documents/{document}/view', [PageController::class, 'viewDocument'])->name('documents.view');
    Route::get('/documents/{document}/download', [PageController::class, 'downloadDocument'])->name('documents.download');
    Route::post('/documents', [PageController::class, 'uploadDocument'])->middleware('role:scc,deputy')->name('documents.store');

    // Lecturer notifications (shown inside the web page)
    Route::post('/notifications/{notification}/dismiss', [PageController::class, 'dismissNotification'])->name('notifications.dismiss');

    // Curriculum upload (Deputy and SCC. SCC is locked per catalog year inside the controller)
    Route::middleware('role:scc,deputy')->group(function (){
        Route::get('/curriculum', [CurriculumController::class, 'index'])->name('curriculum.index');
        Route::post('/curriculum/preview', [CurriculumController::class, 'preview'])->name('curriculum.preview');
        Route::post('/curriculum/confirm', [CurriculumController::class, 'confirm'])->name('curriculum.confirm');
        Route::post('/curriculum/cancel', [CurriculumController::class, 'cancel'])->name('curriculum.cancel');
        Route::get('/curriculum/{year}', [CurriculumController::class, 'show'])->whereNumber('year')->name('curriculum.show');
    });

    // Lecturer: fill in exam questions
    Route::middleware('role:lecturer,lecturer_pic')->group(function () {
        Route::get('/questions', [PageController::class, 'questions'])->name('questions.index');
        Route::get('/questions/create', [PageController::class, 'createQuestion'])->name('questions.create');
        Route::post('/questions', [PageController::class, 'storeQuestion'])->name('questions.store');
        Route::delete('/questions/{question}/draft', [PageController::class, 'deleteDraft'])->whereNumber('question')->name('questions.draft.destroy');
        Route::post('questions/preview', [PageController::class, 'previewQuestion'])->name('questions.preview');
        Route::post('questions/preview/docx', [PageController::class, 'previewQuestionDocx'])->name('questions.preview.docx');
    });

    // Lecturer: Upload images in text editor
    Route::post('/questions/images', [QuestionImageController::class, 'store'])
        ->middleware('role:lecturer,lecturer_pic')
        ->name('questions.images.store');
    Route::get('/storage/question-images/{filename}', [QuestionImageController::class, 'show'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('questions.images.show');

    // View one exam (lecturer: own exams; SCC/Deputy: everything submitted)
    Route::get('/questions/{question}', [PageController::class, 'showQuestion'])->whereNumber('question')->name('questions.show');

    // Preview saved exam (lecturer for own exam, SCC/Deputy for all)
    Route::get('/questions/{question}/preview', [PageController::class, 'previewSavedQuestion'])
        ->whereNumber('question')->name('questions.preview.saved');

    Route::get('/questions/{question}/preview/docx', [PageController::class, 'previewSavedQuestionDocx'])
        ->whereNumber('question')->name('questions.preview.saved.docx');

    // SCC and Deputy can revise / update exam content
    Route::middleware('role:scc,deputy')->group(function () {
        Route::put('/questions/{question}', [PageController::class, 'updateQuestion'])->whereNumber('question')->name('questions.update');
        Route::get('/exam-recheck', [PageController::class, 'examRecheck'])->name('exam-recheck');
    });

    // SCC
    Route::middleware('role:scc')->group(function () {
        Route::get('/exam-generate', [PageController::class, 'examGenerate'])->name('exam-generate');
        Route::post('/questions/{question}/generate', [PageController::class, 'generateQuestion'])->whereNumber('question')->name('questions.generate');
        Route::post('/questions/{question}/approve', [PageController::class, 'approveQuestion'])->whereNumber('question')->name('questions.approve');
        Route::get('/pic-assignments', [PageController::class, 'picAssignments'])->name('pic-assignments.index');
        Route::post('/pic-assignments/sync', [PageController::class, 'syncDdpsVariants'])->name('pic-assignments.sync');
        Route::post('/pic-assignments', [PageController::class, 'savePicAssignment'])->name('pic-assignments.store');
        Route::delete('/pic-assignments/{assignment}', [PageController::class, 'deletePicAssignment'])->name('pic-assignments.destroy');
    });

    // Deputy (Copy Center, Lecturer Excel Import, & Course Variants/PIC Overview)
    Route::middleware('role:deputy')->group(function () {
        Route::get('/deputy/variants', [PageController::class, 'deputyVariants'])->name('deputy.variants');
        Route::post('/deputy/variants', [PageController::class, 'deputyAddVariant'])->name('deputy.variants.store');
        Route::delete('/deputy/variants/{assignment}', [PageController::class, 'deputyDeleteVariant'])->name('deputy.variants.destroy');
        Route::get('/import-dosen', [ExamImportController::class, 'form'])->name('lecturer-import.form');
        Route::post('/import-dosen', [ExamImportController::class, 'import'])->name('lecturer-import.submit');
        Route::post('/questions/{question}/request-revision', [PageController::class, 'requestRevision'])->whereNumber('question')->name('questions.request-revision');
        Route::post('/questions/{question}/finalize', [PageController::class, 'finalizeQuestion'])->whereNumber('question')->name('questions.finalize');
        Route::get('/copy-center', [PageController::class, 'copyCenter'])->name('copy-center.index');
        Route::get('/copy-center/{job}', [PageController::class, 'showCopyCenterJob'])->name('copy-center.show');
        Route::post('/copy-center/{job}', [PageController::class, 'updateCopyCenterJob'])->name('copy-center.update');
    });
});
