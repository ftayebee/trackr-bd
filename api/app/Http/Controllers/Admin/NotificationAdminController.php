<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverPlatformEvent;
use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Support\AdminAudit;
use App\Support\PlatformEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NotificationAdminController extends Controller
{
    public function index()
    {
        $routes = array_fill_keys(array_keys(PlatformEvents::EVENTS), []);
        foreach (DB::table('notification_routes')->orderBy('channel_id')->get() as $row) {
            if (isset($routes[$row->event])) {
                $routes[$row->event][] = (int) $row->channel_id;
            }
        }

        return response()->json([
            'channels' => NotificationChannel::orderBy('id')->get()->map(fn ($c) => $this->channel($c))->values(),
            'routes' => $routes,
            'events' => PlatformEvents::catalogue(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['email', 'slack', 'webhook'])],
            'name' => ['required', 'string', 'max:80'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $config = $request->validate(DeliverPlatformEvent::sender($data['type'])::rules())['config'];

        $secret = null;
        if ($data['type'] === 'webhook') {
            $config['secret'] = $secret = Str::random(40);
        }
        $channel = NotificationChannel::create([...$data, 'config' => $config]);

        // Spec: every event goes to the email channel by default.
        if ($channel->type === 'email') {
            DB::table('notification_routes')->insertOrIgnore(
                array_map(fn ($e) => ['channel_id' => $channel->id, 'event' => $e], array_keys(PlatformEvents::EVENTS))
            );
        }
        AdminAudit::record('notification_channel.created', $channel, null, ['type' => $channel->type, 'name' => $channel->name]);

        return response()->json(array_filter([
            'data' => $this->channel($channel),
            'signing_secret' => $secret,
        ]), 201);
    }

    public function update(Request $request, NotificationChannel $channel)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        if ($request->has('config')) {
            $rules = DeliverPlatformEvent::sender($channel->type)::rules();
            // A secret left out keeps its current value.
            if ($channel->type === 'slack' && ! $request->filled('config.url')) {
                unset($rules['config.url']);
            }
            $config = $request->validate($rules)['config'] ?? [];
            $data['config'] = [...$channel->config, ...$config];
        }
        $channel->update($data);
        AdminAudit::record('notification_channel.updated', $channel, null, ['fields' => array_keys($data)]);

        return response()->json(['data' => $this->channel($channel)]);
    }

    public function destroy(NotificationChannel $channel)
    {
        AdminAudit::record('notification_channel.deleted', $channel, null, ['name' => $channel->name]);
        $channel->delete();

        return response()->noContent();
    }

    public function routes(Request $request)
    {
        $data = $request->validate([
            'routes' => ['required', 'array'],
            'routes.*' => ['array'],
            'routes.*.*' => ['integer', Rule::exists('notification_channels', 'id')],
        ]);
        $events = array_intersect(array_keys($data['routes']), array_keys(PlatformEvents::EVENTS));

        DB::transaction(function () use ($data, $events) {
            DB::table('notification_routes')->whereIn('event', $events)->delete();
            foreach ($events as $event) {
                DB::table('notification_routes')->insertOrIgnore(array_map(
                    fn ($id) => ['channel_id' => $id, 'event' => $event], array_unique($data['routes'][$event])
                ));
            }
        });
        AdminAudit::record('notification_routes.updated', null, null, ['events' => array_values($events)]);

        return $this->index();
    }

    public function test(NotificationChannel $channel)
    {
        $delivery = NotificationDelivery::create([
            'channel_id' => $channel->id,
            'event' => 'test',
            'payload' => ['summary' => 'If you can read this, the channel works.', 'sent_by' => request()->user()->email],
            'status' => 'pending',
        ]);
        DeliverPlatformEvent::deliver($delivery->setRelation('channel', $channel), rethrow: false);

        return response()->json(['data' => $this->delivery($delivery)]);
    }

    public function deliveries(Request $request)
    {
        $rows = NotificationDelivery::with('channel')
            ->when($request->integer('channel'), fn ($q, $id) => $q->where('channel_id', $id))
            ->when($request->string('status')->value(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('event')->value(), fn ($q, $e) => $q->where('event', $e))
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'data' => $rows->getCollection()->map(fn ($d) => $this->delivery($d))->values(),
            'meta' => [
                'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(),
                'total' => $rows->total(), 'from' => $rows->firstItem(), 'to' => $rows->lastItem(),
            ],
        ]);
    }

    public function resend(NotificationDelivery $delivery)
    {
        $delivery->forceFill(['status' => 'pending', 'error' => null, 'response_code' => null, 'attempts' => 0])->save();
        DeliverPlatformEvent::dispatch($delivery->id);
        AdminAudit::record('notification_delivery.resent', $delivery);

        return response()->json(['data' => $this->delivery($delivery->fresh('channel'))]);
    }

    private function channel(NotificationChannel $c): array
    {
        return [
            'id' => $c->id, 'type' => $c->type, 'name' => $c->name, 'enabled' => $c->enabled,
            'config' => $c->maskedConfig(), 'created_at' => $c->created_at,
        ];
    }

    private function delivery(NotificationDelivery $d): array
    {
        return [
            'id' => $d->id, 'channel' => $d->channel ? ['id' => $d->channel->id, 'name' => $d->channel->name, 'type' => $d->channel->type] : null,
            'event' => $d->event, 'status' => $d->status, 'response_code' => $d->response_code, 'error' => $d->error,
            'attempts' => $d->attempts, 'payload' => $d->payload, 'created_at' => $d->created_at, 'updated_at' => $d->updated_at,
        ];
    }
}
