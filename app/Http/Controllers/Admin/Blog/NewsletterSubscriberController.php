<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin: Suscriptores del boletín de Educación en Salud.
 */
class NewsletterSubscriberController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAccess($request);
        $filters = $this->filters($request);

        $subscribers = NewsletterSubscriber::query()
            ->with('article:id,title,slug')
            ->filter($filters)
            ->orderByDesc('subscribed_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (NewsletterSubscriber $subscriber) => [
                'id' => $subscriber->id,
                'email' => $subscriber->email,
                'name' => $subscriber->name,
                'type' => $subscriber->type(),
                'type_label' => $subscriber->typeLabel(),
                'status' => $subscriber->status,
                'status_label' => NewsletterSubscriber::STATUSES[$subscriber->status] ?? $subscriber->status,
                'source_label' => NewsletterSubscriber::SOURCES[$subscriber->source] ?? $subscriber->source,
                'article_title' => $subscriber->article?->title,
                'subscribed_label' => $subscriber->subscribed_at?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D MMM YYYY, HH:mm'),
                'unsubscribed_label' => $subscriber->unsubscribed_at?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D MMM YYYY, HH:mm'),
            ]);

        return Inertia::render('Admin/Blog/Subscribers/Index', [
            'subscribers' => $subscribers,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'type' => $filters['type'] ?? '',
            ],
            'typeOptions' => collect(NewsletterSubscriber::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'statusOptions' => collect(NewsletterSubscriber::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'counts' => [
                'total' => NewsletterSubscriber::query()->count(),
                'active' => NewsletterSubscriber::query()->where('status', NewsletterSubscriber::STATUS_ACTIVE)->count(),
                'unsubscribed' => NewsletterSubscriber::query()->where('status', NewsletterSubscriber::STATUS_UNSUBSCRIBED)->count(),
                'registered' => NewsletterSubscriber::query()->registered()->count(),
                'visitors' => NewsletterSubscriber::query()->visitors()->count(),
                'filtered' => $subscribers->total(),
            ],
            'exportUrl' => route('admin.blog.subscribers.export', array_filter($filters)),
            'capabilities' => ['manageAll' => true],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeAccess($request);
        $filters = $this->filters($request);
        $filename = 'suscriptores-boletin-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            fputcsv($out, ['Correo', 'Nombre', 'Tipo', 'Estado', 'Origen', 'Artículo', 'Fecha de suscripción', 'Fecha de baja', 'IP']);

            NewsletterSubscriber::query()->with('article:id,title')->filter($filters)
                ->orderByDesc('subscribed_at')->orderByDesc('id')
                ->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $subscriber) {
                        fputcsv($out, array_map(fn ($value) => $this->safeCell($value), [
                            $subscriber->email,
                            $subscriber->name,
                            $subscriber->typeLabel(),
                            NewsletterSubscriber::STATUSES[$subscriber->status] ?? $subscriber->status,
                            NewsletterSubscriber::SOURCES[$subscriber->source] ?? $subscriber->source,
                            $subscriber->article?->title,
                            $subscriber->subscribed_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                            $subscriber->unsubscribed_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                            $subscriber->ip_address,
                        ]));
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function update(Request $request, NewsletterSubscriber $subscriber)
    {
        $this->authorizeAccess($request);

        $data = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(NewsletterSubscriber::STATUSES))]]);

        $subscriber->forceFill([
            'status' => $data['status'],
            'unsubscribed_at' => $data['status'] === NewsletterSubscriber::STATUS_UNSUBSCRIBED ? now() : null,
        ])->save();

        return back()->flashMessage($data['status'] === NewsletterSubscriber::STATUS_UNSUBSCRIBED
            ? 'Suscriptor dado de baja.'
            : 'Suscriptor reactivado.');
    }

    public function destroy(Request $request, NewsletterSubscriber $subscriber)
    {
        $this->authorizeAccess($request);

        $subscriber->delete();

        return back()->flashMessage('Suscriptor eliminado.');
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);
    }

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(NewsletterSubscriber::STATUSES))],
            'type' => ['nullable', 'in:'.implode(',', array_keys(NewsletterSubscriber::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]), fn ($value) => $value !== null && $value !== '');
    }

    /** Evita inyección de fórmulas al abrir el CSV en Excel. */
    private function safeCell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
