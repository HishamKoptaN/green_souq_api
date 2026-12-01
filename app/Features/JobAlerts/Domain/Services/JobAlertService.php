<?php

namespace App\Features\JobAlerts\Domain\Services;

use App\Features\Firebase\Domain\UseCases\FirebaseUseCases;
use App\Features\JobAlerts\Data\Models\JobAlert;
use App\Features\Jobs\Data\Models\Job;
use App\Features\Notifications\Data\Models\Notification;
use App\Features\Users\Data\Models\User;
use App\Features\Users\Domain\Enums\UserType;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Messaging\CloudMessage;
use Throwable;

/**
 * يسجّل تنبيهات الباحثين عن عمل عند غياب الوظائف المناسبة،
 * ويُشعرهم فور نشر وظيفة جديدة في تخصصهم.
 */
class JobAlertService
{
    public function registerOnAppOpen(User $user): void
    {
        if ($user->user_type !== UserType::JobSeeker->value) {
            return;
        }

        $specialization = trim((string) $user->bio);
        if ($specialization === '' || $this->hasOpenJobsFor($specialization)) {
            JobAlert::where('user_id', $user->id)->update(['is_active' => false]);

            return;
        }

        JobAlert::updateOrCreate(
            ['user_id' => $user->id],
            ['specialization' => $specialization, 'is_active' => true],
        );
    }

    public function notifyOnJobCreated(Job $job): void
    {
        if ($job->status !== 'open') {
            return;
        }

        JobAlert::query()->where('is_active', true)->each(function (JobAlert $alert) use ($job) {
            if (! $this->matches($job, $alert->specialization)) {
                return;
            }

            $this->notify($job, $alert);
            $alert->update(['is_active' => false]);
        });
    }

    private function hasOpenJobsFor(string $specialization): bool
    {
        return Job::query()->where('status', 'open')->get()->contains(
            fn (Job $job) => $this->matches($job, $specialization)
        );
    }

    private function matches(Job $job, string $specialization): bool
    {
        $terms = collect(preg_split('/\s+/', trim($specialization)) ?: [])
            ->filter(fn ($term) => mb_strlen($term) >= 3)
            ->map(fn ($term) => mb_strtolower($term));

        if ($terms->isEmpty()) {
            return false;
        }

        $haystack = mb_strtolower($job->title.' '.$job->description.' '.$job->company_name);

        return $terms->contains(fn ($term) => str_contains($haystack, $term));
    }

    private function notify(Job $job, JobAlert $alert): void
    {
        $title = 'فرصة عمل جديدة في تخصصك';
        $body = $job->title.($job->company_name ? ' - '.$job->company_name : '');

        $notification = Notification::create([
            'title' => $title,
            'body' => $body,
            'type' => 'job_alert',
            'data' => ['job_id' => $job->id],
        ]);
        DB::table('notification_user')->insertOrIgnore([
            'notification_id' => $notification->id,
            'user_id' => $alert->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tokens = DB::table('fcm_tokens')
            ->where('user_id', $alert->user_id)
            ->pluck('fcm_token')
            ->filter()
            ->all();

        if ($tokens === []) {
            return;
        }

        try {
            $message = CloudMessage::new()
                ->withNotification(['title' => $title, 'body' => $body])
                ->withData([
                    'type' => 'job_alert',
                    'job_id' => (string) $job->id,
                    'title' => $title,
                    'body' => $body,
                ]);
            app(FirebaseUseCases::class)->getMessaging()->sendMulticast($message, $tokens);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
