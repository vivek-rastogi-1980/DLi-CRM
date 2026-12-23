@push('modals')
    <div class="modal fade" id="complete-dialog" tabindex="-1" data-bs-focus="false" aria-labelledby="complete-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title" id="complete-title">Complete</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancel"></button>
                </div>
                <div class="modal-body">
                    <x-field name="type" id="complete-type" label="How did you do it?" value="Call" fresh :options="collect(App\Enums\ActivityType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->value])->all()" />
                    <x-field name="outcome" id="complete-outcome" label="What happened?" rows="2" fresh />
                    <x-field name="next_action" id="complete-next" label="What is next?" maxlength="255" fresh star />
                    <x-field name="next_action_at" id="complete-next-at" label="When?" data-datetime fresh star hint="If the deal is finished, cancel and move it to Won or Lost instead." />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
@endpush
@push('scripts')
    <script src="{{ asset('js/follow-ups.js') }}?v={{ filemtime(public_path('js/follow-ups.js')) }}"></script>
@endpush
