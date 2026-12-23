@unless (request()->routeIs('clients.create'))
    <div class="modal fade" id="add-client" data-bs-focus="false" tabindex="-1" aria-labelledby="add-client-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
            <form class="modal-content" method="post" action="{{ route('clients.store') }}" data-client-form novalidate>
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title" id="add-client-title">Add client</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @include('clients.fields', ['client' => null, 'prefix' => 'add-', 'fresh' => true])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Save client</button>
                </div>
            </form>
        </div>
    </div>
@endunless
<datalist id="client-sources">
    @foreach (config('crm.sources') as $source)
        <option value="{{ $source }}"></option>
    @endforeach
</datalist>
