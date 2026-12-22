{{-- Asks for the details that a stage needs. pipeline.js shows one of the three groups. --}}
@push('modals')
    <div class="modal fade" id="move-dialog" tabindex="-1" data-bs-focus="false" aria-labelledby="move-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title" id="move-title"></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancel"></button>
                </div>
                <div class="modal-body">
                    <fieldset data-group="Won">
                        <x-field name="value" id="move-value" label="Final value (₹)" type="number" min="0" step="0.01" inputmode="decimal" fresh star />
                        <x-field name="closed_on" id="move-closed-on" label="Closing date" :value="App\Support\Format::now()->toDateString()" data-date data-max="{{ App\Support\Format::now()->toDateString() }}" fresh star />
                    </fieldset>
                    <fieldset data-group="Lost">
                        <x-field name="lost_reason" id="move-lost-reason" label="Why was it lost?" rows="3" maxlength="500" fresh star />
                    </fieldset>
                    <fieldset data-group="reopen">
                        <x-field name="next_action" id="move-next-action" label="Next action" maxlength="255" fresh star />
                        <x-field name="next_action_at" id="move-next-action-at" label="Next action date" data-datetime fresh star />
                    </fieldset>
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
    <script src="{{ asset('vendor/sortablejs/Sortable.min.js') }}"></script>
    <script src="{{ asset('js/pipeline.js') }}?v={{ filemtime(public_path('js/pipeline.js')) }}"></script>
@endpush
