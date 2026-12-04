<x-filament-panels::page>
    @if ($this->isPlatformStaff())
        @include('filament.console.partials.site-switcher')
    @endif

    @php $matrix = $this->matrix; $roles = $this->roles; $account = $this->account(); @endphp

    <style>
        .rp-card { border:1px solid rgba(148,163,184,.35); border-radius:12px; padding:15px 16px; overflow-x:auto; }
        .rp-intro { font-size:13px; color:#64748b; margin:0 0 12px; max-width:70ch; }
        .rp-table { width:100%; border-collapse:collapse; font-size:13.5px; }
        .rp-table th, .rp-table td { padding:8px 10px; border-top:1px solid rgba(148,163,184,.2); text-align:center; }
        .rp-table th:first-child, .rp-table td:first-child { text-align:left; }
        .rp-table thead th { border-top:0; font-size:12px; color:#64748b; font-weight:700; }
        .rp-group td { font-size:11.5px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.04em; background:rgba(148,163,184,.08); text-align:left !important; }
        .rp-switch { width:38px; height:22px; border-radius:99px; border:0; cursor:pointer; position:relative; background:rgba(148,163,184,.45); }
        .rp-switch::after { content:''; position:absolute; top:3px; left:3px; width:16px; height:16px; border-radius:50%; background:#fff; transition:left .15s; }
        .rp-switch.on { background:#4f46e5; }
        .rp-switch.on::after { left:19px; }
        .rp-switch:disabled { cursor:not-allowed; opacity:.55; }
        .rp-reset { font-size:11.5px; font-weight:600; padding:3px 8px; border-radius:6px; cursor:pointer; border:1px solid rgba(148,163,184,.4); background:transparent; color:inherit; margin-top:4px; }
    </style>

    <div class="rp-card">
        @if ($account === null)
            <p class="rp-intro">{{ __('Pick a client site to edit its company’s permissions.') }}</p>
        @else
            <p class="rp-intro">{{ __('Choose what Managers and Techs at :company can do. Owners can always do everything. Changes apply right away, only to your company.', ['company' => $account->name]) }}</p>

            <table class="rp-table">
                <thead>
                    <tr>
                        <th>{{ __('Permission') }}</th>
                        @foreach ($roles as $role)
                            <th>
                                {{ $role['label'] }}
                                @if ($role['configurable'])
                                    <br><button class="rp-reset" wire:click="resetRole('{{ $role['value'] }}')">{{ __('Reset') }}</button>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($matrix as $group)
                        <tr class="rp-group"><td colspan="{{ count($roles) + 1 }}">{{ $group['group'] }}</td></tr>
                        @foreach ($group['rows'] as $row)
                            <tr wire:key="perm-{{ $row['value'] }}">
                                <td>{{ $row['label'] }}</td>
                                @foreach ($roles as $role)
                                    @php $on = $row['roles'][$role['value']]; @endphp
                                    <td>
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked="{{ $on ? 'true' : 'false' }}"
                                            aria-label="{{ $role['label'] }}: {{ $row['label'] }}"
                                            class="rp-switch {{ $on ? 'on' : '' }}"
                                            @disabled(! $role['configurable'])
                                            @if ($role['configurable']) wire:click="toggle('{{ $role['value'] }}', '{{ $row['value'] }}')" @endif
                                        ></button>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
