<?php

namespace Database\Factories;

use App\Models\TimeOffAllowance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeOffAllowance>
 */
class TimeOffAllowanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'year' => now()->year,
            'vacation_days' => '15.00',
            'sick_days' => '5.00',
        ];
    }
}
