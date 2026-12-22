<a class="btn btn-primary text-nowrap" href="{{ route('clients.create') }}" @unless (request()->routeIs('clients.create')) data-bs-toggle="modal" data-bs-target="#add-client" @endunless>
    <i class="bi bi-plus-lg" aria-hidden="true"></i> Add client
</a>
