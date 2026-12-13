<?php

namespace App\Http\Controllers\Api;

use App\Enums\DomainStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContainerResource;
use App\Models\Container;
use Illuminate\Http\Request;

/** What the Trackr BD WordPress plugin needs: its container's URLs, and the plugin update feed. */
class PluginController extends Controller
{
    public function container(Request $request)
    {
        /** @var Container $container */
        $container = $request->attributes->get('container');
        $container->loadMissing(['region', 'plan']);
        $custom = $container->domains()->where('kind', 'custom')->where('status', DomainStatus::Active->value)
            ->orderBy('id')->pluck('host')->all();
        $builtin = ContainerResource::publicUrl($container->builtinHost());

        return response()->json([
            'public_id' => $container->public_id,
            'name' => $container->name,
            'status' => $container->status->value,
            'region' => $container->region->code,
            'plan' => $container->plan?->code,
            'builtin_url' => $builtin,
            'server_url' => $custom ? ContainerResource::publicUrl($custom[0]) : $builtin,
            'custom_domains' => $custom,
        ]);
    }

    /** The plugin's self-hosted update feed, written by wordpress-plugin/build.sh. */
    public function update()
    {
        $feed = json_decode((string) @file_get_contents(resource_path('wp-plugin.json')), true);

        return is_array($feed)
            ? response()->json($feed)
            : response()->json(['error' => 'no_release', 'message' => 'No plugin release is published yet.'], 404);
    }
}
