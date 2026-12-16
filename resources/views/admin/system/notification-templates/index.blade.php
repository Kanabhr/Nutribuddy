@extends('layouts.admin')
@php
    $title = 'Notification Center & Gateway Setup';
    $subTitle = 'System / SMTP, AiSensy WhatsApp & Defined Templates';
@endphp

@section('content')
    <style>
        .nc-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            transition: box-shadow 0.15s ease;
        }

        .nc-kpi-card:hover {
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        .nc-nav-tabs {
            border-bottom: 1px solid #e2e8f0;
            gap: 8px;
        }

        .nc-nav-tabs .nav-link {
            border: 1px solid transparent;
            border-radius: 10px 10px 0 0;
            color: #475569;
            font-weight: 600;
            font-size: 13.5px;
            padding: 10px 18px;
            background: transparent;
        }

        .nc-nav-tabs .nav-link:hover {
            color: #0f172a;
            background: #f8fafc;
        }

        .nc-nav-tabs .nav-link.active {
            color: #5b21b6;
            background: #ffffff;
            border-color: #e2e8f0 #e2e8f0 #ffffff;
            box-shadow: 0 -2px 0 #7c3aed inset;
        }

        .nc-event-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #ffffff;
            overflow: hidden;
        }

        .nc-event-head {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 20px;
        }

        .nc-sample-mail {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #7c3aed;
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 13px;
            color: #334155;
        }

        .nc-sample-wa {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-left: 3px solid #10b981;
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 13px;
            color: #064e3b;
        }

        .nc-param-chip {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11.5px;
            background: #f1f5f9;
            color: #0f172a;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 2px 7px;
            margin: 2px 4px 2px 0;
        }
    </style>

    {{-- Top Readiness & Queue Strip --}}
    <div class="row g-3 mb-20">
        <div class="col-md-6 col-xl-3">
            <div class="nc-kpi-card h-100">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <span class="text-xs fw-semibold text-secondary">SMTP Mailer</span>
                    @if (!empty($channelSettings['has_mail_password']) || ($channelSettings['mail_mailer'] ?? '') === 'log')
                        <span class="badge bg-success-100 text-success-600">Configured</span>
                    @else
                        <span class="badge bg-warning-100 text-warning-600">Password Unset</span>
                    @endif
                </div>
                <div class="fw-bold text-dark fs-6">{{ strtoupper($channelSettings['mail_mailer'] ?? 'smtp') }} ·
                    {{ $channelSettings['mail_host'] ?: '127.0.0.1' }}</div>
                <div class="text-xs text-secondary mt-1">From: {{ $channelSettings['mail_from_address'] ?: 'Not set' }}</div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="nc-kpi-card h-100">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <span class="text-xs fw-semibold text-secondary">AiSensy WhatsApp API</span>
                    @if (!empty($channelSettings['aisensy_enabled']) && !empty($channelSettings['has_aisensy_api_key']))
                        <span class="badge bg-success-100 text-success-600">Active &amp; Ready</span>
                    @elseif (empty($channelSettings['aisensy_enabled']))
                        <span class="badge bg-secondary-subtle text-dark">Disabled</span>
                    @else
                        <span class="badge bg-danger-100 text-danger-600">API Key Missing</span>
                    @endif
                </div>
                <div class="fw-bold text-dark fs-6">{{ !empty($channelSettings['aisensy_enabled']) ? 'Enabled' : 'Paused' }}
                    · {{ $queueHealth['active_whatsapp_count'] ?? 0 }} campaigns on</div>
                <div class="text-xs text-secondary mt-1">OTP Campaign:
                    {{ $channelSettings['aisensy_otp_campaign'] ?: 'Unset' }}</div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="nc-kpi-card h-100">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <span class="text-xs fw-semibold text-secondary">MySQL Queue Health</span>
                    <span
                        class="badge {{ ($queueHealth['failed_jobs'] ?? 0) > 0 ? 'bg-danger-100 text-danger-600' : 'bg-success-100 text-success-600' }}">
                        {{ ($queueHealth['failed_jobs'] ?? 0) > 0 ? $queueHealth['failed_jobs'] . ' Failed' : 'Healthy' }}
                    </span>
                </div>
                <div class="fw-bold text-dark fs-6">{{ $queueHealth['pending_jobs'] ?? 0 }} Pending Jobs</div>
                <div class="text-xs text-secondary mt-1">Driver:
                    {{ strtoupper($queueHealth['queue_connection'] ?? 'database') }} · Cache:
                    {{ strtoupper($queueHealth['cache_store'] ?? 'database') }}</div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="nc-kpi-card h-100">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <span class="text-xs fw-semibold text-secondary">Notification Coverage</span>
                    <button class="btn btn-xs btn-outline-secondary py-0 px-2" type="button" data-bs-toggle="collapse"
                        data-bs-target="#notifTemplateGuide" aria-expanded="false" aria-controls="notifTemplateGuide">
                        Show Placeholders
                    </button>
                </div>
                <div class="fw-bold text-dark fs-6">{{ $queueHealth['active_email_count'] ?? 0 }} Order Emails ·
                    {{ collect($definedSystemMails)->flatten(1)->count() }} System Mails</div>
                <div class="text-xs text-secondary mt-1">Read-only templates &amp; centralized API keys</div>
            </div>
        </div>
    </div>

    {{-- Collapsible Reference Variable Guide (Read-Only) --}}
    <div id="notifTemplateGuide" class="collapse mb-20">
        <div class="card border radius-12">
            <div class="card-header bg-light py-12 px-20">
                <h6 class="mb-0 text-dark text-sm">Defined Template Parameters Reference (Read-Only)</h6>
            </div>
            <div class="card-body p-20">
                <p class="text-sm text-secondary mb-12">When registering WhatsApp utility templates in AiSensy, ensure your
                    template variables (<code>@{{ 1 }}</code>, <code>@{{ 2 }}</code>, ...)
                    follow the exact parameter order displayed on each notification card.</p>
                <div class="row g-2">
                    @foreach ($placeholders as $key => $description)
                        <div class="col-md-6 text-sm text-dark">
                            <code>{{ '{' . $key . '}' }}</code> <span class="text-secondary">— {{ $description }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Main Tab Navigation --}}
    <ul class="nav nav-tabs nc-nav-tabs mb-20" id="notifCenterTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="btn-tab-orders" data-bs-toggle="tab" data-bs-target="#tab-orders"
                type="button" role="tab">
                Order &amp; Lifecycle Notifications
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="btn-tab-system-mails" data-bs-toggle="tab" data-bs-target="#tab-system-mails"
                type="button" role="tab">
                Defined System Emails ({{ collect($definedSystemMails)->flatten(1)->count() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="btn-tab-settings" data-bs-toggle="tab" data-bs-target="#tab-settings"
                type="button" role="tab">
                SMTP, AiSensy &amp; Test Tools
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="btn-tab-logs" data-bs-toggle="tab" data-bs-target="#tab-logs" type="button"
                role="tab">
                Recent sends ({{ $logs->count() }})
            </button>
        </li>
    </ul>

    <div class="tab-content" id="notifCenterTabContent">
        {{-- TAB 1: ORDER & LIFECYCLE NOTIFICATIONS (NO TEXT/VARIABLE EDITING — CLEAN TOGGLES, CAMPAIGN NAMES & SAMPLE PREVIEWS) --}}
        <div class="tab-pane fade show active" id="tab-orders" role="tabpanel">
            @foreach ($events as $eventKey => $event)
                <div class="nc-event-card mb-20">
                    <div class="nc-event-head d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h6 class="mb-0 text-dark">{{ $event['label'] }}</h6>
                            <span class="text-xs text-secondary">Event key: <code>{{ $eventKey }}</code></span>
                        </div>
                        <span class="badge bg-light text-dark border">Queued Notification</span>
                    </div>
                    <div class="p-20">
                        <div class="row g-4">
                            @foreach ($event['channels'] as $channel)
                                @php $template = $templates[$eventKey][$channel] ?? null; @endphp
                                <div class="col-lg-6">
                                    @if (!$template)
                                        <p class="text-sm text-secondary mb-0">Template row missing. Run migrations.</p>
                                    @else
                                        <form method="POST"
                                            action="{{ route('admin.system.notification-templates.update', $template) }}"
                                            class="h-100 d-flex flex-column justify-content-between">
                                            @csrf
                                            @method('PUT')
                                            <div>
                                                <div class="d-flex justify-content-between align-items-center mb-12">
                                                    <span class="fw-bold text-sm text-dark">
                                                        {{ $channel === 'email' ? 'Email Template' : 'AiSensy WhatsApp Template' }}
                                                    </span>
                                                    <div class="form-check form-switch m-0">
                                                        <input type="hidden" name="enabled" value="0">
                                                        <input class="form-check-input" type="checkbox" name="enabled"
                                                            value="1" id="enabled-{{ $template->id }}"
                                                            @checked($template->enabled)>
                                                        <label class="form-check-label text-sm fw-semibold text-dark"
                                                            for="enabled-{{ $template->id }}">
                                                            {{ $template->enabled ? 'Enabled' : 'Disabled' }}
                                                        </label>
                                                    </div>
                                                </div>

                                                @if ($channel === 'email')
                                                    @php
                                                        $renderedSubject = strtr(
                                                            (string) $template->subject,
                                                            $sampleValues,
                                                        );
                                                        $renderedBody = strtr((string) $template->body, $sampleValues);
                                                    @endphp
                                                    <div class="nc-sample-mail mb-12">
                                                        <div class="text-xs fw-bold text-uppercase text-secondary mb-1">
                                                            Defined Email Sample</div>
                                                        <div class="fw-bold text-dark mb-2">Subject:
                                                            {{ $renderedSubject }}</div>
                                                        <div class="text-dark"
                                                            style="white-space: pre-line; line-height: 1.55;">
                                                            {{ $renderedBody }}</div>
                                                    </div>
                                                @else
                                                    <div class="mb-12">
                                                        <label
                                                            class="form-label text-xs fw-semibold text-dark mb-1">AiSensy
                                                            Campaign Name</label>
                                                        <input type="text" name="whatsapp_campaign"
                                                            class="form-control form-control-sm" maxlength="100"
                                                            value="{{ old('whatsapp_campaign', $template->whatsapp_campaign) }}"
                                                            placeholder="e.g. {{ $eventKey }}_utility">
                                                    </div>
                                                    <div class="nc-sample-wa mb-12">
                                                        <div class="text-xs fw-bold text-uppercase mb-1">Fixed AiSensy
                                                            Parameter Order</div>
                                                        <div class="mb-2">
                                                            @forelse ((array) $template->whatsapp_params as $idx => $paramKey)
                                                                <span
                                                                    class="nc-param-chip">&#123;&#123;{{ $idx + 1 }}&#125;&#125;
                                                                    = {{ $paramKey }}</span>
                                                            @empty
                                                                <span class="text-xs">No parameters</span>
                                                            @endforelse
                                                        </div>
                                                        <div class="text-xs">
                                                            <strong>Sample Preview Values:</strong>
                                                            {{ collect((array) $template->whatsapp_params)->map(fn($p, $i) => '{' . '{' . ($i + 1) . '}' . '}: ' . ($sampleValues['{' . $p . '}'] ?? $p))->implode(' | ') }}
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>

                                            <div class="mt-2">
                                                <button type="submit" class="btn btn-primary-600 btn-sm px-16">Save
                                                    {{ $channel === 'email' ? 'Email' : 'WhatsApp' }} Setting</button>
                                            </div>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach

            @if ($lifecycleCampaigns->isNotEmpty())
                <div class="nc-event-card mt-24">
                    <div class="nc-event-head">
                        <h6 class="mb-0 text-dark">Extended AiSensy WhatsApp Campaigns (Returns, AutoPay Subscriptions
                            &amp; Diet)</h6>
                        <span class="text-xs text-secondary">Paste your approved AiSensy utility campaign name matching the
                            fixed parameter order shown on each card.</span>
                    </div>
                    <div class="p-20">
                        @foreach ($lifecycleCampaigns as $groupName => $items)
                            <h6 class="text-sm fw-bold text-primary-600 mb-12 {{ !$loop->first ? 'mt-20' : '' }}">
                                {{ $groupName }}</h6>
                            <div class="row g-3">
                                @foreach ($items as $campaign)
                                    <div class="col-lg-6">
                                        <form method="POST"
                                            action="{{ route('admin.system.notification-templates.lifecycle.update', $campaign) }}"
                                            class="border rounded-3 p-16 h-100 d-flex flex-column justify-content-between bg-white">
                                            @csrf
                                            @method('PUT')
                                            <div>
                                                <div class="d-flex justify-content-between align-items-start gap-2 mb-10">
                                                    <div>
                                                        <strong
                                                            class="text-sm text-dark d-block">{{ $campaign->label }}</strong>
                                                        <span
                                                            class="text-xs text-secondary">{{ $campaign->description }}</span>
                                                    </div>
                                                    <div class="form-check form-switch m-0">
                                                        <input type="hidden" name="enabled" value="0">
                                                        <input class="form-check-input" type="checkbox" name="enabled"
                                                            value="1" id="lc-enabled-{{ $campaign->id }}"
                                                            @checked($campaign->enabled)>
                                                    </div>
                                                </div>

                                                <div class="mb-10">
                                                    <label class="form-label text-xs fw-semibold text-dark mb-1">AiSensy
                                                        Campaign Name</label>
                                                    <input type="text" name="campaign_name"
                                                        class="form-control form-control-sm" maxlength="100"
                                                        value="{{ old('campaign_name', $campaign->campaign_name) }}"
                                                        placeholder="e.g. {{ $campaign->event }}">
                                                </div>

                                                <div class="nc-sample-wa mb-12">
                                                    <div class="mb-1">
                                                        @foreach ((array) $campaign->template_params as $idx => $paramName)
                                                            <span
                                                                class="nc-param-chip">&#123;&#123;{{ $idx + 1 }}&#125;&#125;={{ $paramName }}</span>
                                                        @endforeach
                                                    </div>
                                                    @if ($campaign->sample_message)
                                                        <div class="mt-2" style="line-height: 1.5;">
                                                            <strong>Defined Sample Message:</strong><br>
                                                            {{ $campaign->sample_message }}
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                            <div>
                                                <button type="submit" class="btn btn-primary-600 btn-sm">Save
                                                    Campaign</button>
                                            </div>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- TAB 2: ALL DEFINED SYSTEM EMAILS (READ-ONLY SAMPLES + LIVE HTML MODAL PREVIEW) --}}
        <div class="tab-pane fade" id="tab-system-mails" role="tabpanel">
            @foreach ($definedSystemMails as $categoryName => $mailItems)
                <div class="nc-event-card mb-20">
                    <div class="nc-event-head">
                        <h6 class="mb-0 text-dark">{{ $categoryName }}</h6>
                    </div>
                    <div class="p-20">
                        <div class="row g-3">
                            @foreach ($mailItems as $item)
                                <div class="col-lg-6">
                                    <div
                                        class="border rounded-3 p-16 h-100 d-flex flex-column justify-content-between bg-white">
                                        <div>
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-8">
                                                <strong class="text-sm text-dark">{{ $item['name'] }}</strong>
                                                <span
                                                    class="badge {{ $item['audience'] === 'Admin' ? 'bg-warning-100 text-warning-600' : 'bg-info-100 text-info-600' }}">
                                                    {{ $item['audience'] }}
                                                </span>
                                            </div>
                                            <div class="text-xs text-secondary mb-10">
                                                <strong>Trigger:</strong> {{ $item['trigger'] }}
                                            </div>
                                            <div class="nc-sample-mail mb-12">
                                                <div class="fw-bold text-dark mb-1">{{ $item['subject'] }}</div>
                                                <div class="text-secondary">{{ $item['summary'] }}</div>
                                            </div>
                                        </div>
                                        <div>
                                            <button type="button"
                                                class="btn btn-outline-primary btn-sm js-preview-system-mail"
                                                data-preview-url="{{ route('admin.system.notification-templates.preview-mail', $item['key']) }}"
                                                data-mail-name="{{ $item['name'] }}">
                                                Preview Rendered Mail
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- TAB 3: SMTP, AISENSY API CREDENTIALS & DIAGNOSTIC TEST TOOLS --}}
        <div class="tab-pane fade" id="tab-settings" role="tabpanel">
            <div class="row g-4 mb-24">
                {{-- SMTP Credentials Form --}}
                <div class="col-xl-6">
                    <div class="nc-event-card h-100">
                        <div class="nc-event-head d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-0 text-dark">SMTP &amp; Email Configuration</h6>
                                <span class="text-xs text-secondary">Credentials are stored encrypted in DB and override
                                    <code>.env</code> at runtime.</span>
                            </div>
                            <span
                                class="badge {{ !empty($channelSettings['has_mail_password']) ? 'bg-success-100 text-success-600' : 'bg-warning-100 text-warning-600' }}">
                                {{ !empty($channelSettings['has_mail_password']) ? 'Password Saved' : 'No Password Saved' }}
                            </span>
                        </div>
                        <div class="p-20">
                            <form method="POST" action="{{ route('admin.system.notification-templates.smtp.update') }}">
                                @csrf
                                @method('PUT')
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label text-xs fw-semibold text-dark">Mailer Driver</label>
                                        <select name="mail_mailer" class="form-select form-select-sm" required>
                                            @foreach (['smtp' => 'SMTP', 'log' => 'Log (Local Dev)', 'sendmail' => 'Sendmail', 'failover' => 'Failover (SMTP + Log)'] as $val => $label)
                                                <option value="{{ $val }}" @selected(($channelSettings['mail_mailer'] ?? 'smtp') === $val)>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label text-xs fw-semibold text-dark">SMTP Host</label>
                                        <input type="text" name="mail_host" class="form-control form-control-sm"
                                            value="{{ old('mail_host', $channelSettings['mail_host'] ?? '') }}"
                                            placeholder="smtp.hostinger.com">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label text-xs fw-semibold text-dark">Port</label>
                                        <input type="number" name="mail_port" class="form-control form-control-sm"
                                            min="1" max="65535"
                                            value="{{ old('mail_port', $channelSettings['mail_port'] ?? '587') }}"
                                            placeholder="587">
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label text-xs fw-semibold text-dark">Encryption</label>
                                        <select name="mail_encryption" class="form-select form-select-sm">
                                            <option value="tls" @selected(($channelSettings['mail_encryption'] ?? 'tls') === 'tls')>TLS (587)</option>
                                            <option value="ssl" @selected(($channelSettings['mail_encryption'] ?? '') === 'ssl')>SSL (465)</option>
                                            <option value="none" @selected(($channelSettings['mail_encryption'] ?? '') === 'none')>None</option>
                                        </select>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label text-xs fw-semibold text-dark">SMTP Username</label>
                                        <input type="text" name="mail_username" class="form-control form-control-sm"
                                            autocomplete="off"
                                            value="{{ old('mail_username', $channelSettings['mail_username'] ?? '') }}"
                                            placeholder="noreply@nutribuddy.com">
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label text-xs fw-semibold text-dark">
                                            SMTP Password
                                            @if (!empty($channelSettings['has_db_mail_password']))
                                                <span class="text-success-600 fw-normal">(Encrypted in DB — leave blank to
                                                    keep existing)</span>
                                            @endif
                                        </label>
                                        <input type="password" name="mail_password" class="form-control form-control-sm"
                                            autocomplete="new-password"
                                            placeholder="Enter new SMTP password to set or rotate">
                                        @if (!empty($channelSettings['has_db_mail_password']))
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox"
                                                    name="clear_mail_password" value="1" id="clearMailPass">
                                                <label class="form-check-label text-xs text-secondary"
                                                    for="clearMailPass">Clear DB password &amp; fall back to
                                                    <code>.env</code></label>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-xs fw-semibold text-dark">From Email Address
                                            *</label>
                                        <input type="email" name="mail_from_address"
                                            class="form-control form-control-sm"
                                            value="{{ old('mail_from_address', $channelSettings['mail_from_address'] ?? '') }}"
                                            placeholder="support@nutribuddy.com" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-xs fw-semibold text-dark">From Display Name *</label>
                                        <input type="text" name="mail_from_name" class="form-control form-control-sm"
                                            value="{{ old('mail_from_name', $channelSettings['mail_from_name'] ?? 'NutriBuddy') }}"
                                            placeholder="NutriBuddy" required>
                                    </div>
                                </div>
                                <div class="mt-16">
                                    <button type="submit" class="btn btn-primary-600 btn-sm px-20">Save SMTP
                                        Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- AiSensy WhatsApp API Form --}}
                <div class="col-xl-6">
                    <div class="nc-event-card h-100">
                        <div class="nc-event-head d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-0 text-dark">AiSensy WhatsApp API Configuration</h6>
                                <span class="text-xs text-secondary">API Key &amp; Webhook Secret are stored encrypted in
                                    DB.</span>
                            </div>
                            <span
                                class="badge {{ !empty($channelSettings['has_aisensy_api_key']) ? 'bg-success-100 text-success-600' : 'bg-danger-100 text-danger-600' }}">
                                {{ !empty($channelSettings['has_aisensy_api_key']) ? 'API Key Saved' : 'API Key Missing' }}
                            </span>
                        </div>
                        <div class="p-20">
                            <form method="POST"
                                action="{{ route('admin.system.notification-templates.whatsapp.update') }}">
                                @csrf
                                @method('PUT')
                                <div class="row g-3">
                                    <div
                                        class="col-12 d-flex align-items-center justify-content-between border rounded p-12 bg-light">
                                        <div>
                                            <strong class="text-sm text-dark d-block">Enable AiSensy WhatsApp
                                                Delivery</strong>
                                            <span class="text-xs text-secondary">Master switch for OTP, Order, Subscription
                                                &amp; Return WhatsApp sends.</span>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input type="hidden" name="aisensy_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" name="aisensy_enabled"
                                                value="1" id="aisensyMasterToggle" @checked(!empty($channelSettings['aisensy_enabled']))>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label text-xs fw-semibold text-dark">
                                            AiSensy API Key
                                            @if (!empty($channelSettings['has_db_aisensy_api_key']))
                                                <span class="text-success-600 fw-normal">(Encrypted in DB — leave blank to
                                                    keep existing)</span>
                                            @endif
                                        </label>
                                        <input type="password" name="aisensy_api_key"
                                            class="form-control form-control-sm" autocomplete="new-password"
                                            placeholder="Paste AiSensy API key to save or rotate">
                                        @if (!empty($channelSettings['has_db_aisensy_api_key']))
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox"
                                                    name="clear_aisensy_api_key" value="1" id="clearAisensyKey">
                                                <label class="form-check-label text-xs text-secondary"
                                                    for="clearAisensyKey">Clear DB key &amp; fall back to
                                                    <code>.env</code></label>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label text-xs fw-semibold text-dark">AiSensy Campaign API
                                            Endpoint *</label>
                                        <input type="url" name="aisensy_endpoint"
                                            class="form-control form-control-sm"
                                            value="{{ old('aisensy_endpoint', $channelSettings['aisensy_endpoint'] ?? 'https://backend.aisensy.com/campaign/t1/api/v2') }}"
                                            required>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-xs fw-semibold text-dark">OTP Campaign Name (Login
                                            &amp; COD)</label>
                                        <input type="text" name="aisensy_otp_campaign"
                                            class="form-control form-control-sm" maxlength="100"
                                            value="{{ old('aisensy_otp_campaign', $channelSettings['aisensy_otp_campaign'] ?? '') }}"
                                            placeholder="e.g. customer_otp_auth">
                                        <small class="text-xs text-secondary">Expects 1 param: <code>@{{ 1 }}
                                                = otp</code></small>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-xs fw-semibold text-dark">Legacy Order Paid Campaign
                                            (Optional)</label>
                                        <input type="text" name="aisensy_order_paid_campaign"
                                            class="form-control form-control-sm" maxlength="100"
                                            value="{{ old('aisensy_order_paid_campaign', $channelSettings['aisensy_order_paid_campaign'] ?? '') }}"
                                            placeholder="Uses Order placed by default">
                                        <small class="text-xs text-secondary">Kept for legacy callers; checkout uses Order
                                            placed.</small>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label text-xs fw-semibold text-dark">
                                            Webhook Secret
                                            @if (!empty($channelSettings['has_db_aisensy_webhook_secret']))
                                                <span class="text-success-600 fw-normal">(Saved)</span>
                                            @endif
                                        </label>
                                        <input type="password" name="aisensy_webhook_secret"
                                            class="form-control form-control-sm" autocomplete="new-password"
                                            placeholder="Optional webhook secret">
                                        @if (!empty($channelSettings['has_db_aisensy_webhook_secret']))
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox"
                                                    name="clear_aisensy_webhook_secret" value="1"
                                                    id="clearAisensyWebhook">
                                                <label class="form-check-label text-xs text-secondary"
                                                    for="clearAisensyWebhook">Clear saved secret</label>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="mt-16">
                                    <button type="submit" class="btn btn-success-600 btn-sm px-20">Save AiSensy
                                        Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 1-Click Live Diagnostics --}}
            <div class="nc-event-card">
                <div class="nc-event-head">
                    <h6 class="mb-0 text-dark">1-Click Live Delivery Diagnostics</h6>
                    <span class="text-xs text-secondary">Sends synchronously using your active SMTP / AiSensy configuration
                        so you see instant results.</span>
                </div>
                <div class="p-20">
                    <div class="row g-4">
                        <div class="col-lg-6">
                            <form method="POST" action="{{ route('admin.system.notification-templates.test-email') }}"
                                class="border rounded-3 p-16 bg-light">
                                @csrf
                                <h6 class="text-sm text-dark mb-10">Send Test Email (SMTP)</h6>
                                <div class="mb-10">
                                    <input type="email" name="recipient_email" class="form-control form-control-sm"
                                        placeholder="admin@example.com" required>
                                </div>
                                <div class="mb-10">
                                    <input type="text" name="subject" class="form-control form-control-sm"
                                        placeholder="Optional subject line">
                                </div>
                                <button type="submit" class="btn btn-primary-600 btn-sm">Send Test Email Now</button>
                            </form>
                        </div>
                        <div class="col-lg-6">
                            <form method="POST"
                                action="{{ route('admin.system.notification-templates.test-whatsapp') }}"
                                class="border rounded-3 p-16 bg-light">
                                @csrf
                                <h6 class="text-sm text-dark mb-10">Send Test AiSensy Campaign</h6>
                                <div class="mb-10">
                                    <input type="text" name="recipient_phone" class="form-control form-control-sm"
                                        placeholder="10-digit WhatsApp mobile (e.g. 9876543210)" required>
                                </div>
                                <div class="mb-10">
                                    <input type="text" name="campaign_name" class="form-control form-control-sm"
                                        placeholder="Exact AiSensy campaign name" required>
                                </div>
                                <div class="mb-10">
                                    <input type="text" name="sample_params" class="form-control form-control-sm"
                                        placeholder="Comma-separated params (e.g. Asha, ORD-1001, Rs. 550)">
                                </div>
                                <button type="submit" class="btn btn-success-600 btn-sm">Send Test WhatsApp Now</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- TAB 4: RECENT DELIVERY LOGS --}}
        <div class="tab-pane fade" id="tab-logs" role="tabpanel">
            <div class="nc-event-card">
                <div class="nc-event-head d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="mb-0 text-dark">Recent sends (latest 40)</h6>
                        <span class="text-xs text-secondary">Shared-hosting Cron: <code>php artisan queue:work database
                                --queue=high,notifications,default --stop-when-empty --max-time=50</code></span>
                    </div>
                </div>
                <div class="p-20">
                    <div class="table-responsive">
                        <table class="table bordered-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>When</th>
                                    <th>Target</th>
                                    <th>Event</th>
                                    <th>Channel</th>
                                    <th>Status</th>
                                    <th>Recipient</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    <tr>
                                        <td class="text-nowrap text-xs">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                        <td>
                                            @if ($log->order)
                                                <a href="{{ route('admin.ecommerce.orders.show', $log->order) }}"
                                                    class="fw-semibold">{{ $log->order->order_number }}</a>
                                            @elseif ($log->entity_type && $log->entity_id)
                                                <span
                                                    class="text-xs text-secondary">{{ str_replace('_', ' ', ucfirst($log->entity_type)) }}
                                                    #{{ $log->entity_id }}</span>
                                            @endif
                                        </td>
                                        <td class="text-sm text-dark">
                                            {{ $events[$log->event]['label'] ?? ($lifecycleLabels[$log->event] ?? $log->event) }}
                                        </td>
                                        <td>
                                            <span
                                                class="badge {{ $log->channel === 'email' ? 'bg-primary-100 text-primary-600' : 'bg-success-100 text-success-600' }}">
                                                {{ $log->channel === 'email' ? 'Email' : 'WhatsApp' }}
                                            </span>
                                        </td>
                                        <td>
                                            @if ($log->status === 'sent')
                                                <span class="badge bg-success-100 text-success-600 px-2">Sent</span>
                                            @elseif ($log->status === 'failed')
                                                <span class="badge bg-danger-100 text-danger-600 px-2">Failed</span>
                                            @else
                                                <span
                                                    class="badge bg-warning-100 text-warning-600 px-2">{{ ucfirst($log->status) }}</span>
                                            @endif
                                        </td>
                                        <td class="text-xs text-dark">{{ $log->recipient ?: '-' }}</td>
                                        <td class="text-xs text-secondary">{{ $log->error ?: 'Delivered cleanly' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-secondary py-24">No notifications
                                            dispatched yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Live Email Preview Modal --}}
    <div class="modal fade" id="systemMailPreviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h6 class="modal-title mb-0" id="previewModalTitle">Email Preview</h6>
                        <small class="text-secondary" id="previewModalSubject"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="min-height: 520px; background: #fffbf5;">
                    <iframe id="previewMailFrame" title="Email Preview"
                        style="width: 100%; height: 540px; border: 0;"></iframe>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Preserve active tab across form submissions via URL hash (#tab-orders, #tab-settings, etc.)
                const hash = window.location.hash;
                if (hash) {
                    const targetBtn = document.querySelector('#notifCenterTabs button[data-bs-target="' + hash + '"]');
                    if (targetBtn && window.bootstrap?.Tab) {
                        new bootstrap.Tab(targetBtn).show();
                    }
                }

                document.querySelectorAll('#notifCenterTabs button[data-bs-toggle="tab"]').forEach(function(btn) {
                    btn.addEventListener('shown.bs.tab', function(e) {
                        const target = e.target.getAttribute('data-bs-target');
                        if (target) {
                            history.replaceState(null, '', target);
                        }
                    });
                });

                // Live Email HTML preview loader
                const modalEl = document.getElementById('systemMailPreviewModal');
                const frameEl = document.getElementById('previewMailFrame');
                const titleEl = document.getElementById('previewModalTitle');
                const subjectEl = document.getElementById('previewModalSubject');

                document.querySelectorAll('.js-preview-system-mail').forEach(function(btn) {
                    btn.addEventListener('click', async function() {
                        const url = btn.getAttribute('data-preview-url');
                        const name = btn.getAttribute('data-mail-name') || 'Email Preview';
                        titleEl.textContent = name;
                        subjectEl.textContent = 'Loading rendered email...';
                        frameEl.srcdoc =
                            '<div style="font-family:sans-serif;padding:32px;color:#475569;">Rendering preview...</div>';

                        if (modalEl && window.bootstrap?.Modal) {
                            bootstrap.Modal.getOrCreateInstance(modalEl).show();
                        }

                        try {
                            const res = await fetch(url, {
                                headers: {
                                    'Accept': 'application/json'
                                }
                            });
                            const data = await res.json();
                            subjectEl.textContent = 'Subject: ' + (data.subject || '');
                            frameEl.srcdoc = data.html ||
                                '<p style="padding:20px">Empty email template.</p>';
                        } catch (err) {
                            subjectEl.textContent = 'Unable to load preview';
                            frameEl.srcdoc =
                                '<p style="padding:20px;color:#dc2626">Could not render preview.</p>';
                        }
                    });
                });
            });
        </script>
    @endpush
@endsection
