<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Attachment> */
class AttachmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'path' => 'media/'.fake()->unique()->uuid().'.png',
            'mime_type' => 'image/png',
            'size_bytes' => fake()->numberBetween(1000, 500000),
        ];
    }
}
