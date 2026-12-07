@if (session('status'))
    <div class="nb-alert nb-alert-pass mb-4" role="status">
        <i class="bi bi-check-circle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div>{{ session('status') }}</div>
    </div>
@endif

@if (session('error'))
    <div class="nb-alert nb-alert-fail mb-4" role="alert">
        <i class="bi bi-exclamation-octagon-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div>{{ session('error') }}</div>
    </div>
@endif

@if ($errors->any())
    <div class="nb-alert nb-alert-fail mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div>
            <div class="fw-bold mb-1">Periksa kembali data yang dimasukkan:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
