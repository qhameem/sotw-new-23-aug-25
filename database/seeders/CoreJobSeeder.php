<?php

namespace Database\Seeders;

use App\Models\CoreJob;
use Illuminate\Database\Seeder;

class CoreJobSeeder extends Seeder
{
    public function run(): void
    {
        $jobs = [
            'transcribe-meetings' => ['Transcribe meeting recordings', 'Turn spoken audio from meetings into a written transcript.'],
            'schedule-meetings' => ['Schedule meetings', 'Find a mutually available time and book a meeting.'],
            'send-email-newsletters' => ['Send email newsletters', 'Write and distribute recurring email publications to subscribers.'],
            'monitor-website-uptime' => ['Monitor website uptime', 'Check whether a website is reachable and alert someone when it goes down.'],
            'create-invoices' => ['Create and send invoices', 'Prepare and send bills to customers for goods or services.'],
            'build-websites' => ['Build and publish websites', 'Create and publish web pages for a personal site or business.'],
            'manage-team-tasks' => ['Manage team tasks', 'Assign work and track its progress through completion.'],
            'generate-images-from-text' => ['Generate images from text', 'Create new images from written descriptions.'],
        ];

        foreach ($jobs as $slug => [$name, $definition]) {
            CoreJob::firstOrCreate(['slug' => $slug], compact('name', 'definition'));
        }
    }
}
