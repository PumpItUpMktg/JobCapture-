<x-filament-panels::page>
    @if ($this->isPlatformStaff())
        @include('filament.console.partials.site-switcher')
    @endif

    @php $roster = $this->roster; $people = $this->people; @endphp

    <style>
        .td-wrap { display:flex; flex-direction:column; gap:18px; }
        .td-card { border:1px solid rgba(148,163,184,.35); border-radius:12px; padding:15px 16px; }
        .td-card h3 { margin:0 0 6px; font-size:14.5px; }
        .td-note { font-size:12.5px; color:#64748b; margin:0 0 10px; max-width:75ch; }
        .td-row { display:flex; align-items:center; gap:12px; flex-wrap:wrap; border-top:1px solid rgba(148,163,184,.2); padding:10px 0; }
        .td-id { flex:1 1 220px; min-width:0; }
        .td-name { font-size:14px; font-weight:600; margin:0; }
        .td-meta { font-size:12px; color:#94a3b8; }
        .td-group h4 { margin:10px 0 2px; font-size:12px; color:#64748b; text-transform:uppercase; letter-spacing:.04em; }
        .td-badge { font-size:11px; font-weight:700; padding:2px 8px; border-radius:99px; margin-left:6px; }
        .td-badge.st-active { background:rgba(22,163,74,.15); color:#15803d; }
        .td-badge.st-invited { background:rgba(79,70,229,.12); color:#4f46e5; }
        .td-badge.st-inactive, .td-badge.st-locked { background:rgba(220,38,38,.12); color:#dc2626; }
        .td-btn { font-size:12.5px; font-weight:600; padding:6px 11px; border-radius:8px; cursor:pointer; border:1px solid rgba(148,163,184,.4); background:transparent; color:inherit; }
        .td-btn.danger { border-color:rgba(220,38,38,.5); color:#dc2626; }
        .td-input { font-size:13px; padding:6px 9px; border-radius:8px; border:1px solid rgba(148,163,184,.4); background:transparent; color:inherit; width:100%; }
    </style>

    <div class="td-wrap">
        @if ($this->lastIssued)
            <div class="td-card" style="border-color:#4f46e5;">
                <h3>{{ __('New sign-in code for :name', ['name' => $this->lastIssued['name']]) }}</h3>
                <p class="td-note">{{ __('We emailed it if the tech has an email address. Otherwise give them this link and code.') }}</p>
                <input class="td-input" type="text" readonly value="{{ $this->lastIssued['link'] }}">
                <input class="td-input" style="margin-top:6px;" type="text" readonly value="{{ $this->lastIssued['code'] }}">
                <button class="td-btn" style="margin-top:8px;" wire:click="dismissIssued">{{ __('Done') }}</button>
            </div>
        @endif

        <div class="td-card">
            <h3>{{ __('Capture devices') }}</h3>
            <p class="td-note">{{ __('Signing a phone out stops it at once. Jobs already saved on that phone stay on it and upload after the tech signs in again.') }}</p>
            @forelse ($roster as $group)
                <div class="td-group" wire:key="dev-group-{{ $group['site_id'] }}">
                    <h4>{{ $group['site'] }}</h4>
                    @foreach ($group['techs'] as $t)
                        <div class="td-row" wire:key="dev-{{ $t['id'] }}">
                            <div class="td-id">
                                <p class="td-name">{{ $t['name'] }} <span class="td-badge st-{{ $t['status'] }}">{{ __($t['status_label']) }}</span></p>
                                <span class="td-meta">{{ $t['last_active'] ? __('Last used :when', ['when' => $t['last_active']]) : __('Never signed in') }}</span>
                            </div>
                            @if ($t['status'] === 'inactive')
                                <button class="td-btn" wire:click="reactivate('{{ $t['id'] }}')">{{ __('Reactivate') }}</button>
                            @else
                                <button class="td-btn" wire:click="newCode('{{ $t['id'] }}')">{{ __('New sign-in code') }}</button>
                                <button class="td-btn danger" wire:click="signOut('{{ $t['id'] }}')">{{ __('Sign out') }}</button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="td-note">{{ __('No capture devices yet.') }}</p>
            @endforelse
        </div>

        <div class="td-card">
            <h3>{{ __('People') }}</h3>
            <p class="td-note">{{ __('Locking someone signs out all their devices and keeps them out until you unlock them.') }}</p>
            @forelse ($people as $p)
                <div class="td-row" wire:key="person-{{ $p['id'] }}">
                    <div class="td-id">
                        <p class="td-name">{{ $p['name'] }} @if ($p['locked'])<span class="td-badge st-locked">{{ __('Locked') }}</span>@endif</p>
                        <span class="td-meta">{{ $p['role'] }}{{ $p['email'] !== '' ? ' · '.$p['email'] : '' }}</span>
                    </div>
                    @unless ($p['self'])
                        @if ($p['locked'])
                            <button class="td-btn" wire:click="unlock('{{ $p['id'] }}')">{{ __('Unlock') }}</button>
                        @else
                            <button class="td-btn danger" wire:click="lock('{{ $p['id'] }}')">{{ __('Lock out') }}</button>
                        @endif
                    @endunless
                </div>
            @empty
                <p class="td-note">{{ __('No one here yet.') }}</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
