@if (session('status'))
    <x-nb.alert variant="pass" class="mb-4">
        {{ session('status') }}
    </x-nb.alert>
@endif

@if (session('error'))
    <x-nb.alert variant="fail" class="mb-4">
        {{ session('error') }}
    </x-nb.alert>
@endif

@if ($errors->any())
    <x-nb.alert variant="fail" title="Periksa kembali data yang dimasukkan:" class="mb-4">
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-nb.alert>
@endif
