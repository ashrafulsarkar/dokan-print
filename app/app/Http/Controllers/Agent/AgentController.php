<?php

namespace App\Http\Controllers\Agent;

use App\Actions\CreateOrder;
use App\Actions\FinalizeUpload;
use App\Enums\OrderSource;
use App\Enums\PrintJobStatus;
use App\Enums\PrintJobType;
use App\Enums\UploadKind;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\PhotoPreset;
use App\Models\PrintJob;
use App\Models\Upload;
use App\Services\Devices\DeviceService;
use App\Services\Files\FileStore;
use App\Services\Orders\TokenService;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Desktop agent API, prefix /api/agent (§13.1). */
class AgentController extends Controller
{
    public function __construct(private PrintService $printing, private SignalService $signals, private DeviceService $devices) {}

    public function pair(Request $request, DeviceService $devices): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:60'],
            'os' => ['nullable', 'string', 'max:40'],
            'version' => ['nullable', 'string', 'max:20'],
        ]);

        $result = $devices->pair($data['code'], $data['name'], $data['os'] ?? null, $data['version'] ?? null);

        if (! $result) {
            return response()->json(['message' => 'Invalid or expired pairing code.'], 422);
        }

        $shop = $result['device']->shop;
        $this->signals->bump($shop);

        return response()->json([
            'device_token' => $result['token'],
            'shop' => ['id' => $shop->id, 'name' => $shop->name],
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'version' => ['nullable', 'string', 'max:20'],
            'printers' => ['nullable', 'array', 'max:50'],
            'printers.*' => ['string', 'max:200'],
            'paused' => ['nullable', 'boolean'],
            'os' => ['nullable', 'string', 'max:40'],
        ]);

        $wasOnline = $device->isOnline();
        $device->forceFill([
            'agent_version' => $data['version'] ?? $device->agent_version,
            'printers' => $data['printers'] ?? $device->printers,
            'paused' => (bool) ($data['paused'] ?? false),
            'os' => $data['os'] ?? $device->os,
            'last_seen_at' => now(),
        ])->save();

        if (! $wasOnline) {
            $this->signals->bump($device->shop); // dashboard banner turns green
        }

        return response()->json([
            'config' => [
                'document_printer' => $device->document_printer,
                'photo_printer' => $device->photo_printer,
                'color_printer' => $device->color_printer,
                'accepts' => $device->accepts ?? ['document', 'photo'],
                'poll_seconds' => (int) config('dokanprint.signal_poll_seconds'),
            ],
            'shop' => ['id' => $device->shop->id, 'name' => $device->shop->name],
            // Offline the agent counts on from here (decision 98).
            'token' => ['date' => today()->toDateString(), 'last' => app(TokenService::class)->current($device->shop)],
            'signal_url' => $this->signals->absoluteUrl($device->shop),
            'push_url' => $this->signals->pushUrl($device->shop),
            'latest_version' => $this->devices->latestAgentVersion(),
            'download_url' => config('dokanprint.agent_download_url'),
        ]);
    }

    public function next(Request $request): JsonResponse|Response
    {
        $device = $this->device($request);
        $job = $this->printing->claimNext($device);

        if (! $job) {
            return response()->noContent();
        }

        return response()->json($this->printing->payload($job, $device));
    }

    public function file(Request $request, PrintJob $job, FileStore $files): StreamedResponse
    {
        $this->ownJob($request, $job);
        $item = $job->item;
        $path = $job->type === PrintJobType::Convert ? $item->original_path : $item->print_path;

        abort_unless($path && $files->exists($path), 410);

        $name = $job->type === PrintJobType::Convert ? $item->original_name : "job{$job->id}.pdf";

        return $files->disk()->download($path, $name);
    }

    public function status(Request $request, PrintJob $job): JsonResponse
    {
        $this->ownJob($request, $job);
        $data = $request->validate([
            'status' => ['required', 'in:printed,failed'],
            'error' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($job->status === PrintJobStatus::Claimed, 409);
        $job = $this->printing->report($job, $data['status'], $data['error'] ?? null);

        return response()->json(['id' => $job->id, 'status' => $job->status->value]);
    }

    public function converted(Request $request, PrintJob $job): JsonResponse
    {
        $this->ownJob($request, $job);
        abort_unless($job->type === PrintJobType::Convert && $job->status === PrintJobStatus::Claimed, 409);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:102400'],
            'page_count' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $item = $this->printing->converted($job, $data['file'], (int) $data['page_count']);

        return response()->json(['item_id' => $item->id, 'page_count' => $item->page_count]);
    }

    /** Shop defaults for the counter window (§9.7). */
    public function defaults(Request $request): JsonResponse
    {
        $shop = $this->device($request)->shop;

        return response()->json([
            'shop' => ['id' => $shop->id, 'name' => $shop->name],
            'defaults' => [
                'photo_preset_id' => $shop->default_photo_preset_id,
                'photo_copies' => $shop->default_photo_copies,
                'photo_paper' => $shop->default_photo_paper,
                'doc_copies' => $shop->default_doc_copies,
                'doc_color' => $shop->default_doc_color,
                'doc_paper' => $shop->default_doc_paper,
            ],
            'presets' => $shop->photoPresets()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (PhotoPreset $p) => $p->engineRules())->values(),
            'chunk_bytes' => (int) config('dokanprint.chunk_bytes'),
            'credit_customers' => [], // §8.10 arrives in phase 2
        ]);
    }

    /** Chunked upload from the counter folder (§9.7). Same rules as the customer page. */
    public function counterUpload(Request $request, ChunkedUploadService $uploads, FinalizeUpload $finalize): JsonResponse
    {
        $shop = $this->device($request)->shop;
        $chunkKb = (int) ceil(config('dokanprint.chunk_bytes') / 1024) + 1;

        $request->validate([
            'upload_id' => ['nullable', 'string', 'size:26'],
            'kind' => ['required_without:upload_id', 'in:photo,document'],
            'name' => ['required_without:upload_id', 'string', 'max:255'],
            'size' => ['required_without:upload_id', 'integer', 'min:1'],
            'total_chunks' => ['required_without:upload_id', 'integer', 'min:1', 'max:1000'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', "max:{$chunkKb}"],
            'mask' => ['nullable', 'file', 'max:6144'],
            'final' => ['nullable', 'file', 'max:6144'],
            'thumb' => ['nullable', 'file', 'max:1024'],
            'photo_params' => ['nullable', 'string', 'max:20000'],
            'warnings' => ['nullable', 'string', 'max:2000'],
            'page_count' => ['nullable', 'integer', 'min:1'],
        ]);

        $upload = $request->input('upload_id')
            ? Upload::query()->whereNull('order_item_id')->findOrFail($request->input('upload_id'))
            : $uploads->start($shop, UploadKind::from($request->input('kind')), $request->input('name'), $request->integer('size'), $request->integer('total_chunks'), 'counter', $request->ip());

        $complete = $uploads->receive($upload, $request->integer('chunk_index'), $request->file('chunk'));

        if ($complete && ! $upload->completed_at) {
            $upload = $finalize->handle($upload, $request->only(['mask', 'final', 'thumb', 'photo_params', 'warnings', 'page_count']));
        }

        return response()->json(['upload_id' => $upload->id, 'received' => $upload->received_chunks, 'complete' => $complete]);
    }

    /**
     * Counter order (§9.7): source = counter, same daily token series. The device token only
     * ever creates orders in its own shop.
     */
    public function counterOrder(Request $request, CreateOrder $create): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.upload_id' => ['required', 'string', 'size:26', 'distinct'],
            'items.*.preset_id' => ['nullable', 'integer'],
            'items.*.copies' => ['nullable', 'integer', 'min:1', 'max:500'],
            'items.*.color' => ['nullable', 'boolean'],
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:1000'],
            'print' => ['nullable', 'boolean'],
            // Made offline and sent later (decision 98): the agent's own id, the token and time
            // it gave, and which uploads it already printed itself.
            'client_ref' => ['nullable', 'string', 'size:26', 'alpha_num'],
            'token_no' => ['nullable', 'required_with:created_at', 'integer', 'min:1', 'max:100000'],
            'created_at' => ['nullable', 'required_with:token_no', 'date', 'after:-3 days', 'before:+10 minutes'],
            'printed' => ['nullable', 'array', 'max:50'],
            'printed.*' => ['string', 'size:26'],
        ]);

        $clientRef = $data['client_ref'] ?? null;
        $existed = $clientRef !== null && $device->shop->orders()->where('client_ref', $clientRef)->exists();
        $order = $create->handle($device->shop, $data, OrderSource::Counter);

        if (! $existed && ! empty($data['printed'])) {
            $this->printing->printedOffline($order, $data['printed'], $device, $order->created_at);
        }

        // "অর্ডার বানান ও প্রিন্ট": documents print straight away; photos still need review.
        if (! $existed && empty($data['printed']) && $request->boolean('print')) {
            foreach ($order->items as $item) {
                if (! $item->isPhoto() && $item->processing_status->value === 'ready' && $item->print_path) {
                    $this->printing->queue($item, null);
                }
            }
        }

        return response()->json([
            'order_id' => $order->id,
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            // Set when the offline token was taken meanwhile: "টোকেন ১৩ → ১৬".
            'offline_token_no' => $order->offline_token_no,
        ], $existed ? 200 : 201);
    }

    private function device(Request $request): Device
    {
        return $request->attributes->get('device');
    }

    private function ownJob(Request $request, PrintJob $job): void
    {
        $device = $this->device($request);
        abort_unless($job->shop_id === $device->shop_id && $job->device_id === $device->id, 404);
    }
}
