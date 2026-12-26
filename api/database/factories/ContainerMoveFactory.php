<?php

namespace Database\Factories;

use App\Enums\ContainerMoveStatus;
use App\Models\ContainerMove;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A queued move from Europe to Asia. Give it a container: `->for($container)`.
 *
 * @extends Factory<ContainerMove>
 */
class ContainerMoveFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'from_region_id' => fn () => Region::where('code', 'eu')->value('id'),
            'to_region_id' => fn () => Region::where('code', 'global')->value('id'),
            'status' => ContainerMoveStatus::Queued,
        ];
    }

    public function status(ContainerMoveStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function failed(string $error): static
    {
        return $this->state(['status' => ContainerMoveStatus::Failed, 'error' => $error]);
    }
}
