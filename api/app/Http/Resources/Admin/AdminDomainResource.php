<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\DomainResource;
use Illuminate\Http\Request;

/** A domain as admins see it: the customer view plus its container and workspace. */
class AdminDomainResource extends DomainResource
{
    public function toArray(Request $request): array
    {
        $container = $this->relationLoaded('container') ? $this->container : null;

        return [
            ...parent::toArray($request),
            'container' => $container ? ['id' => $container->id, 'public_id' => $container->public_id, 'name' => $container->name] : null,
            'workspace' => $container?->workspace ? ['id' => $container->workspace->id, 'name' => $container->workspace->name] : null,
        ];
    }
}
