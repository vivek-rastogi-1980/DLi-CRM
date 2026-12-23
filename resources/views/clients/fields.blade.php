{{-- Fields shared by the "Add client" dialog, the add page and the edit page. --}}
@php
    $client ??= null;
    $prefix ??= 'client-';
    $fresh ??= false;
@endphp
@php
    $isAdmin = auth()->user()->isAdmin();
    $owners = $isAdmin
        ? App\Models\User::active()->orderBy('name')->get()->when($client, fn ($users) => $users->push($client->owner)->unique('id'))
        : collect();
    $duplicate = $fresh ? null : session('duplicate');
@endphp
{{-- Pressing Enter uses the first button in a form. This one keeps it from choosing "Save anyway". --}}
<button class="d-none" tabindex="-1" aria-hidden="true"></button>
<div class="alert alert-warning" role="alert" data-duplicate @if (! $duplicate) hidden @endif>
    <div data-duplicate-message>{{ $duplicate['message'] ?? '' }}</div>
    <ul class="mb-0 ps-3" data-duplicate-list>
        @foreach ($duplicate['clients'] ?? [] as $match)
            <li><a href="{{ $match['url'] }}">Open {{ $match['name'] }}</a></li>
        @endforeach
    </ul>
    <button class="btn btn-sm btn-outline-secondary mt-2" name="save_anyway" value="1" data-save-anyway @if (! ($duplicate['can_save'] ?? false)) hidden @endif>Save anyway</button>
</div>

<x-field name="name" :id="$prefix.'name'" label="Name" :value="$client?->name" :fresh="$fresh" required maxlength="255" autocomplete="off" />
<div class="row gx-3">
    <div class="col-sm-6">
        <x-field name="phone" :id="$prefix.'phone'" label="Phone" type="tel" :value="$client?->phone" :fresh="$fresh" maxlength="50" autocomplete="off" hint="Phone or email is needed." />
    </div>
    <div class="col-sm-6">
        <x-field name="whatsapp" :id="$prefix.'whatsapp'" label="WhatsApp number" type="tel" :value="$client?->whatsapp" :fresh="$fresh" maxlength="50" autocomplete="off" hint="Leave empty if it is the same as the phone." />
    </div>
    <div class="col-sm-6">
        <x-field name="email" :id="$prefix.'email'" label="Email" type="email" :value="$client?->email" :fresh="$fresh" maxlength="255" autocomplete="off" />
    </div>
    <div class="col-sm-6">
        <x-field name="company" :id="$prefix.'company'" label="Company" :value="$client?->company" :fresh="$fresh" maxlength="255" autocomplete="off" />
    </div>
    <div class="col-sm-6">
        <x-field name="source" :id="$prefix.'source'" label="Source" :value="$client?->source" :fresh="$fresh" maxlength="100" list="client-sources" autocomplete="off" />
    </div>
</div>
@if ($isAdmin)
    <x-field name="owner_id" :id="$prefix.'owner'" label="Owner" :value="$client?->owner_id ?? auth()->id()" :fresh="$fresh" :options="$owners->pluck('name', 'id')->all()" />
@endif

<details class="mb-3" @if ($client || $errors->hasAny(['city', 'address', 'notes', 'status'])) open @endif>
    <summary class="mb-2 text-primary">More details</summary>
    <div class="row gx-3">
        <div class="col-sm-6">
            <x-field name="city" :id="$prefix.'city'" label="City" :value="$client?->city" :fresh="$fresh" maxlength="100" autocomplete="off" />
        </div>
        <div class="col-sm-6">
            <x-field name="status" :id="$prefix.'status'" label="Status" :value="$client?->status->value ?? 'Lead'" :fresh="$fresh"
                :options="collect(App\Enums\ClientStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->value])->all()" />
        </div>
    </div>
    <x-field name="address" :id="$prefix.'address'" label="Address" :value="$client?->address" :fresh="$fresh" rows="2" />
    <x-field name="notes" :id="$prefix.'notes'" label="Notes" :value="$client?->notes" :fresh="$fresh" rows="3" />
</details>

@unless ($client)
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="create_deal" value="1" id="{{ $prefix }}create-deal" @checked(! $fresh && old('create_deal'))>
        <label class="form-check-label" for="{{ $prefix }}create-deal">Also create a first deal</label>
    </div>
    <div class="deal-fields">
        <x-field name="deal_title" :id="$prefix.'deal-title'" label="Deal title" :fresh="$fresh" star maxlength="255" />
        <div class="row gx-3">
            <div class="col-sm-6">
                <x-field name="deal_value" :id="$prefix.'deal-value'" label="Value (₹)" type="number" :fresh="$fresh" min="0" step="0.01" inputmode="decimal" />
            </div>
            <div class="col-sm-6">
                <x-field name="deal_expected_close_date" :id="$prefix.'deal-close'" label="Expected close date" :fresh="$fresh" data-date />
            </div>
            <div class="col-sm-6">
                <x-field name="deal_next_action" :id="$prefix.'deal-action'" label="Next action" :fresh="$fresh" star maxlength="255" placeholder="Call to discuss needs" />
            </div>
            <div class="col-sm-6">
                <x-field name="deal_next_action_at" :id="$prefix.'deal-action-at'" label="Next action date" :fresh="$fresh" star data-datetime />
            </div>
        </div>
    </div>
@endunless
