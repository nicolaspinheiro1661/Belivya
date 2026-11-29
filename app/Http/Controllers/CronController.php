<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Serverless replacement for "cron + queue worker" (Vercel has no long
 * running process for PHP): Vercel Schedules call this endpoint every
 * minute with "Authorization: Bearer <CRON_SECRET>". It runs the Laravel
 * scheduler (reminders, billing deadlines, LGPD pruning) and drains the
 * database queue (emails, WhatsApp) for up to ~45 seconds.
 */
class CronController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.cron.secret');

        abort_if($secret === '' || ! hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 401);

        @set_time_limit(60);

        $schedule = Artisan::call('schedule:run');
        $queue = Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => (int) config('services.cron.queue_seconds', 45),
            '--tries' => 3,
            '--memory' => (int) config('services.cron.queue_memory_mb', 512),
        ]);

        Log::info('cron run', ['schedule_exit' => $schedule, 'queue_exit' => $queue]);

        return response()->json(['schedule' => $schedule, 'queue' => $queue]);
    }
}
