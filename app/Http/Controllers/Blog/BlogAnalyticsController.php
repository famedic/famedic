<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogArticleEvent;
use App\Services\Blog\BlogAnalyticsService;
use App\Services\Blog\BlogCommunityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogAnalyticsController extends Controller
{
    public function __construct(
        private readonly BlogAnalyticsService $analytics,
    ) {}

    public function store(Request $request, string $slug): JsonResponse
    {
        $article = BlogArticle::query()->publiclyVisible()->where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'event_type' => ['required', 'string', Rule::in(BlogArticleEvent::EVENT_TYPES)],
            'session_key' => ['nullable', 'string', 'max:64'],
            'scroll_depth' => ['nullable', 'integer', 'min:0', 'max:100'],
            'read_seconds' => ['nullable', 'integer', 'min:0', 'max:'.BlogAnalyticsService::MAX_READ_SECONDS],
            'referrer' => ['nullable', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'source_hint' => ['nullable', 'string', Rule::in(array_keys(BlogArticleEvent::SOURCES))],
            'cta_label' => ['nullable', 'string', 'max:160'],
            'cta_destination' => ['nullable', 'string', 'max:255'],
            'cta_position' => ['nullable', 'string', 'max:64'],
        ]);

        $user = $request->user();
        $visitorToken = null;
        $shouldSetCookie = false;

        if ($user === null) {
            $visitorToken = $this->resolveVisitorToken($request);

            if ($visitorToken === null) {
                $visitorToken = Str::random(40);
                $shouldSetCookie = true;
            }
        }

        if (empty($validated['referrer']) && $request->headers->has('referer')) {
            $validated['referrer'] = Str::limit((string) $request->headers->get('referer'), 500, '');
        }

        $this->analytics->recordEvent(
            $article,
            $validated,
            $user,
            $visitorToken,
            $request->ip(),
            $request->userAgent(),
            (string) $request->getHost(),
        );

        $response = response()->json(['ok' => true]);

        if ($shouldSetCookie && $visitorToken !== null) {
            $response->cookie(
                BlogCommunityService::VISITOR_COOKIE,
                $visitorToken,
                60 * 24 * 365,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax'
            );
        }

        return $response;
    }

    private function resolveVisitorToken(Request $request): ?string
    {
        $raw = (string) $request->cookie(BlogCommunityService::VISITOR_COOKIE, '');

        if ($raw === '' || ! preg_match('/^[A-Za-z0-9_-]{16,64}$/', $raw)) {
            return null;
        }

        return $raw;
    }
}
