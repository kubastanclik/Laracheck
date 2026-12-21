<?php

use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Http\Controllers\AlertRuleController;
use Phpguard\Laracheck\Http\Controllers\AssetController;
use Phpguard\Laracheck\Http\Controllers\InstallController;
use Phpguard\Laracheck\Http\Controllers\IssueController;
use Phpguard\Laracheck\Http\Controllers\LogController;
use Phpguard\Laracheck\Http\Controllers\MigrationController;
use Phpguard\Laracheck\Http\Controllers\MonitoringController;
use Phpguard\Laracheck\Http\Controllers\OverviewController;
use Phpguard\Laracheck\Http\Controllers\QueryController;
use Phpguard\Laracheck\Http\Controllers\ReleaseController;
use Phpguard\Laracheck\Http\Controllers\RequestController;
use Phpguard\Laracheck\Http\Controllers\SearchController;
use Phpguard\Laracheck\Http\Controllers\SecurityController;
use Phpguard\Laracheck\Http\Controllers\SessionController;
use Phpguard\Laracheck\Http\Controllers\SettingsController;
use Phpguard\Laracheck\Http\Controllers\WebVitalsController;
use Phpguard\Laracheck\Http\Controllers\WebsocketController;

Route::get('/assets/{file}', AssetController::class)->name('asset');
Route::get('/', OverviewController::class)->name('overview');
Route::post('/install', InstallController::class)->name('install');
Route::get('/search', SearchController::class)->name('search');
Route::get('/security', SecurityController::class)->name('security');
Route::get('/websockets', WebsocketController::class)->name('websockets');
Route::get('/migrations', MigrationController::class)->name('migrations');

Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
Route::post('/updates/check', [SettingsController::class, 'checkUpdates'])->name('updates.check');
Route::get('/updates/status', [SettingsController::class, 'updateStatus'])->name('updates.status');
Route::post('/digest/send', [SettingsController::class, 'sendDigest'])->name('digest.send');
Route::post('/replays/prune', [SettingsController::class, 'pruneReplays'])->name('replays.prune');
Route::post('/settings/replay', [SettingsController::class, 'updateReplay'])->name('settings.replay');

Route::get('/issues', [IssueController::class, 'index'])->name('issues.index');
Route::get('/issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
Route::patch('/issues/{issue}', [IssueController::class, 'update'])->name('issues.update');
Route::delete('/issues/{issue}', [IssueController::class, 'destroy'])->name('issues.destroy');
Route::post('/issues/{issue}/assign', [IssueController::class, 'assign'])->name('issues.assign');
Route::post('/issues/{issue}/comments', [IssueController::class, 'comment'])->name('issues.comment');
Route::post('/issues/{issue}/link', [IssueController::class, 'link'])->name('issues.link');

Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
Route::get('/requests/route', [RequestController::class, 'route'])->name('requests.route');
Route::get('/requests/{requestEvent}', [RequestController::class, 'show'])->name('requests.show');
Route::get('/traces/{traceId}', [RequestController::class, 'trace'])->name('traces.show');

Route::get('/queries', [QueryController::class, 'index'])->name('queries.index');
Route::get('/queries/{kind}', [QueryController::class, 'list'])->name('queries.list')->whereIn('kind', QueryController::KINDS);
Route::get('/queries/{hash}', [QueryController::class, 'show'])->name('queries.show')->where('hash', '[0-9a-f]{40}');

Route::get('/releases', [ReleaseController::class, 'index'])->name('releases.index');
Route::get('/releases/{id}', [ReleaseController::class, 'show'])->name('releases.show')->whereNumber('id');

Route::get('/vitals', [WebVitalsController::class, 'index'])->name('vitals');
Route::get('/logs', [LogController::class, 'index'])->name('logs');

Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
Route::get('/sessions/{id}', [SessionController::class, 'show'])->name('sessions.show');
Route::get('/sessions/{id}/replay', [SessionController::class, 'replay'])->name('sessions.replay');

Route::get('/jobs', [MonitoringController::class, 'jobs'])->name('jobs');
Route::get('/scheduled', [MonitoringController::class, 'scheduled'])->name('scheduled');
Route::get('/outgoing', [MonitoringController::class, 'outgoing'])->name('outgoing');
Route::get('/notifications', [MonitoringController::class, 'notifications'])->name('notifications');

Route::get('/alerts', [AlertRuleController::class, 'index'])->name('alerts.index');
Route::get('/alerts/create', [AlertRuleController::class, 'create'])->name('alerts.create');
Route::post('/alerts', [AlertRuleController::class, 'store'])->name('alerts.store');
Route::get('/alerts/{alert}/edit', [AlertRuleController::class, 'edit'])->name('alerts.edit');
Route::put('/alerts/{alert}', [AlertRuleController::class, 'update'])->name('alerts.update');
Route::delete('/alerts/{alert}', [AlertRuleController::class, 'destroy'])->name('alerts.destroy');
Route::post('/alerts/{alert}/test', [AlertRuleController::class, 'test'])->name('alerts.test');
