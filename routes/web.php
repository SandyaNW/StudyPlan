<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

use App\Http\Controllers\TaskController;
use App\Http\Controllers\Auth\SocialiteController;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    $userId = auth()->id();

    // Hitung-hitungan
    $stats = [
        'total' => \App\Models\Task::where('user_id', $userId)->count(),
        'pending' => \App\Models\Task::where('user_id', $userId)->where('status', 'pending')->count(),
        'completed' => \App\Models\Task::where('user_id', $userId)->where('status', 'completed')->count(),
        // Tugas pending yang deadline-nya sudah lewat
        'overdue' => \App\Models\Task::where('user_id', $userId)
            ->where('status', 'pending')
            ->where('deadline', '<', now())
            ->count(),
    ];

    return Inertia::render('Dashboard', [
        'stats' => $stats
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::resource('tasks', TaskController::class)->only(['index', 'store', 'update', 'destroy']);
});

Route::get('/auth/google', [SocialiteController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [SocialiteController::class, 'callback']);
// Route buat putus koneksi Google
Route::delete('/auth/google/disconnect', [App\Http\Controllers\Auth\SocialiteController::class, 'disconnect'])
    ->name('auth.google.disconnect');

Route::get('/notifications/check', function () {
    $now = Carbon::now();

    // Kita kasih "jendela waktu" 2 menit.
    // Artinya: Jika deadline jatuh di menit ini atau menit depan, bunyikan!
    // Tujuannya biar pas pengecekan menitnya beda dikit, tetep ketangkep.

    $tasks = \App\Models\Task::where('user_id', auth()->id())
        ->where('status', 'pending')
        ->where(function ($query) use ($now) {
            $query
                // Cek Pos 24 Jam (1 Hari)
                ->whereBetween('deadline', [$now->copy()->addHours(24), $now->copy()->addHours(24)->addMinutes(2)])

                // Cek Pos 12 Jam
                ->orWhereBetween('deadline', [$now->copy()->addHours(12), $now->copy()->addHours(12)->addMinutes(2)])

                // Cek Pos 1 Jam
                ->orWhereBetween('deadline', [$now->copy()->addHour(), $now->copy()->addHour()->addMinutes(2)])

                // Cek Pos 30 Menit
                ->orWhereBetween('deadline', [$now->copy()->addMinutes(30), $now->copy()->addMinutes(32)]);
        })
        ->first(); // Ambil satu aja cukup buat trigger bunyi

    if ($tasks) {
        // Kita kirim pesan custom biar user tau kenapa bunyi
        $timeRemaining = Carbon::parse($tasks->deadline)->diffForHumans();
        return response()->json([
            'alert' => true,
            'message' => "Tugas '{$tasks->title}' deadline {$timeRemaining}!"
        ]);
    }

    return response()->json(['alert' => false]);
})->middleware(['auth']);

require __DIR__ . '/auth.php';
