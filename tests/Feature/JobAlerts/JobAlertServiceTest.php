<?php

namespace Tests\Feature\JobAlerts;

use App\Features\JobAlerts\Data\Models\JobAlert;
use App\Features\JobAlerts\Domain\Services\JobAlertService;
use App\Features\Jobs\Data\Models\Job;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JobAlertServiceTest extends TestCase
{
    private JobAlertService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('user_type')->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('location')->nullable();
            $table->string('company_name')->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });
        Schema::create('job_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('specialization');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->string('type')->nullable();
            $table->json('data')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
        Schema::create('notification_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id');
            $table->foreignId('user_id');
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
        Schema::create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('fcm_token');
            $table->string('device_type')->nullable();
            $table->timestamps();
        });

        $this->service = new JobAlertService;
    }

    private function seeker(string $bio = 'مهندس زراعي'): User
    {
        return User::create(['name' => 'باحث', 'user_type' => 'jobSeeker', 'bio' => $bio]);
    }

    public function test_registers_alert_when_no_open_job_matches_specialization(): void
    {
        $user = $this->seeker();

        $this->service->registerOnAppOpen($user);

        $this->assertDatabaseHas('job_alerts', [
            'user_id' => $user->id,
            'specialization' => 'مهندس زراعي',
            'is_active' => 1,
        ]);
    }

    public function test_does_not_register_when_an_open_job_already_matches(): void
    {
        $user = $this->seeker();
        Job::create(['title' => 'مطلوب مهندس زراعي', 'description' => 'وصف', 'status' => 'open']);

        $this->service->registerOnAppOpen($user);

        $this->assertDatabaseMissing('job_alerts', ['user_id' => $user->id]);
    }

    public function test_skips_other_user_types_and_empty_specialization(): void
    {
        $this->service->registerOnAppOpen(User::create(['name' => 'مزارع', 'user_type' => 'farmer', 'bio' => 'مهندس زراعي']));
        $this->service->registerOnAppOpen($this->seeker(''));

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_notifies_matching_alert_and_deactivates_it(): void
    {
        $user = $this->seeker();
        $alert = JobAlert::create(['user_id' => $user->id, 'specialization' => 'مهندس زراعي', 'is_active' => true]);
        $job = Job::create(['title' => 'مهندس ري', 'description' => 'عمل ميداني', 'company_name' => 'شركة زراعية', 'status' => 'open']);

        $this->service->notifyOnJobCreated($job);

        $this->assertDatabaseHas('notifications', ['type' => 'job_alert', 'title' => 'فرصة عمل جديدة في تخصصك']);
        $this->assertDatabaseHas('notification_user', ['user_id' => $user->id]);
        $this->assertFalse($alert->fresh()->is_active);
        $this->assertDatabaseMissing('job_alerts', ['id' => $alert->id, 'is_active' => 1]);
    }

    public function test_ignores_closed_or_non_matching_jobs(): void
    {
        $user = $this->seeker();
        $alert = JobAlert::create(['user_id' => $user->id, 'specialization' => 'مهندس زراعي', 'is_active' => true]);
        Job::create(['title' => 'مهندس زراعي', 'description' => 'وصف', 'status' => 'closed']);
        Job::create(['title' => 'طباخ', 'description' => 'وصف', 'status' => 'open']);

        Job::all()->each(fn (Job $job) => $this->service->notifyOnJobCreated($job));

        $this->assertDatabaseCount('notifications', 0);
        $this->assertTrue($alert->fresh()->is_active);
    }
}
