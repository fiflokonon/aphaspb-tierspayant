<?php

namespace Database\Factories;

use App\Enums\HelpVideoAudience;
use App\Models\HelpVideo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HelpVideo>
 */
class HelpVideoFactory extends Factory
{
    /**
     * A published video, meant for everyone. The file itself is not written:
     * a test that streams it puts one on the faked disk.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Formation n° '.fake()->unique()->numberBetween(1, 100_000),
            'description' => fake()->sentence(),
            'audience' => HelpVideoAudience::Everyone,
            'position' => 1,
            'path' => 'help-videos/'.Str::uuid().'.mp4',
            'original_name' => 'formation.mp4',
            'size_bytes' => 1024,
            'received_bytes' => 1024,
            'mime_type' => 'video/mp4',
            'published_at' => now(),
        ];
    }

    /**
     * An upload under way: $received of $size bytes, not yet published.
     */
    public function uploading(int $size = 1024, int $received = 0): static
    {
        return $this->state(fn (): array => [
            'size_bytes' => $size,
            'received_bytes' => $received,
            'mime_type' => null,
            'published_at' => null,
        ]);
    }

    public function meantFor(HelpVideoAudience $audience): static
    {
        return $this->state(fn (): array => ['audience' => $audience]);
    }
}
