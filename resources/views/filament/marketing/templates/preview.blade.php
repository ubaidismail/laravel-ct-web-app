@php
    $previewContact = $previewContact ?? [
        'name' => 'Morgan Lee',
        'first_name' => 'Morgan',
        'last_name' => 'Lee',
        'email' => 'morgan@example.com',
        'company' => 'Northstar Studio',
        'job_title' => 'Marketing Director',
        'industry' => 'Professional services',
        'location' => 'Doha',
        'custom' => ['company_size' => '50–100'],
    ];
    $primary = app(\App\Services\MarketingHtmlSanitizer::class)->sanitize($template->html_body);
    $secondary = app(\App\Services\MarketingHtmlSanitizer::class)->sanitize($template->secondary_html_body ?? '');
    $personalization = app(\App\Services\MarketingPersonalization::class);
    $primary = $personalization->render($primary, $previewContact);
    $secondary = $personalization->render($secondary, $previewContact);
    $signature = $personalization->render(
        app(\App\Services\MarketingHtmlSanitizer::class)->sanitize(\App\Models\MarketingChannel::query()->where('is_active', true)->value('email_signature') ?? ''),
        $previewContact,
    );
    if (trim($signature) !== '') {
        $primary .= '<div class="marketing-email-signature" style="margin-top:24px;text-align:left">'.$signature.'</div>';
    }
    $previewText = $personalization->render($template->preview_text ?? '', $previewContact, false);
    $subject = $personalization->render($template->subject ?? '', $previewContact, false);
    $senderName = $senderName ?? config('mail.from.name', config('app.name'));
    $senderAddress = $senderAddress ?? config('mail.from.address', 'you@example.com');
    if ($template->cta_label && $template->cta_url) {
        $primary .= '<p style="margin:24px 0"><a href="'.e($template->cta_url).'" style="display:inline-block;padding:12px 24px;background:#1abefe;color:#ffffff;text-decoration:none;border-radius:4px">'.e($template->cta_label).'</a></p>';
    }
    if ($previewText !== '') {
        $primary = '<div style="display:none;max-height:0;overflow:hidden;opacity:0">'.e($previewText).'</div>'.$primary;
    }
    $html = app(\App\Services\MarketingEmailLayoutRenderer::class)->render(
        $primary,
        $secondary,
        $template->layout,
        (int) $template->content_width,
    );
    $previewInitial = mb_strtoupper(mb_substr((string) ($previewContact['name'] ?? 'M'), 0, 1));
@endphp

<div class="space-y-5">
    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Inbox preview</p>
        <p class="mt-2 text-sm"><span class="font-medium">From:</span> {{ $senderName }} &lt;{{ $senderAddress }}&gt;</p>
        <p class="mt-1 text-sm"><span class="font-medium">Subject:</span> {{ $subject ?: '(No subject)' }}</p>
        <p class="mt-1 truncate text-sm text-gray-500">{{ $previewText ?: 'No inbox preview text set.' }}</p>
    </div>

    <p class="text-xs text-gray-500">Personalized using {{ $previewContact['name'] ?? $previewContact['email'] ?? 'sample contact' }}@if(!empty($previewContact['email'])) ({{ $previewContact['email'] }})@endif. The selected audience’s first eligible contact is used when available.</p>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_420px]">
        <section class="min-w-0">
            <h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Desktop email</h3>
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <p class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $subject ?: '(No subject)' }}</p>
                    <p class="mt-1 truncate text-xs text-gray-500">{{ $senderName }} &lt;{{ $senderAddress }}&gt; · to {{ $previewContact['email'] ?? 'recipient@example.com' }}</p>
                    @if($previewText !== '')
                        <p class="mt-1 truncate text-xs text-gray-500">{{ $previewText }}</p>
                    @endif
                </div>
                <iframe
                    title="Desktop email preview"
                    sandbox
                    class="h-[620px] w-full bg-white"
                    srcdoc="{{ $html }}"
                ></iframe>
            </div>
        </section>

        <section class="min-w-0">
            <h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Mobile email</h3>
            <div class="mx-auto w-full max-w-[390px] rounded-[2.25rem] border-[8px] border-gray-900 bg-gray-900 p-1 shadow-xl dark:border-gray-600">
                <div class="overflow-hidden rounded-[1.7rem] bg-white">
                    <div class="flex items-center justify-between bg-gray-50 px-5 pb-2 pt-3 text-[10px] font-semibold text-gray-700">
                        <span>9:41</span>
                        <span class="flex items-center gap-1"><span>●●●</span><span>◖</span><span>▰</span></span>
                    </div>
                    <div class="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-600 text-sm font-semibold text-white">{{ $previewInitial }}</div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold text-gray-900">{{ $senderName }}</p>
                            <p class="truncate text-[11px] text-gray-500">{{ $senderAddress }}</p>
                        </div>
                        <span class="text-[10px] text-gray-500">Now</span>
                    </div>
                    <div class="border-b border-gray-200 px-4 py-3">
                        <p class="text-sm font-semibold leading-5 text-gray-900">{{ $subject ?: '(No subject)' }}</p>
                        @if($previewText !== '')
                            <p class="mt-1 line-clamp-2 text-xs leading-4 text-gray-500">{{ $previewText }}</p>
                        @endif
                        <p class="mt-2 text-[10px] text-gray-400">to {{ $previewContact['email'] ?? 'recipient@example.com' }}</p>
                    </div>
                    <iframe
                        title="Mobile email preview"
                        sandbox
                        class="h-[620px] w-full bg-white"
                        srcdoc="{{ $html }}"
                    ></iframe>
                </div>
            </div>
        </section>
    </div>
</div>
