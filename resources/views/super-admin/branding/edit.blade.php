<x-app-layout>
    <x-slot name="header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">App branding</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('super-admin.dashboard') }}">Super Admin</a></li>
                    <li class="breadcrumb-item active">Branding</li>
                </ol>
            </div>
        </div>
    </x-slot>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fas fa-check-circle mr-1"></i> {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-7">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-image mr-2"></i> Platform logo</h3>
                </div>
                <form method="POST" action="{{ route('super-admin.branding.update') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            This logo is used on the sign-in page, organization registration, admin/agent sidebars,
                            and the Telegram Mini App header.
                        </p>

                        <div class="form-group">
                            <label class="font-weight-bold">Upload new logo</label>
                            <div class="custom-file">
                                <input type="file"
                                       name="logo"
                                       id="logo"
                                       class="custom-file-input @error('logo') is-invalid @enderror"
                                       accept="image/png,image/jpeg,image/jpg,image/webp,image/gif,image/svg+xml"
                                       required
                                       onchange="previewLogo(this)">
                                <label class="custom-file-label" for="logo">Choose image…</label>
                            </div>
                            <small class="form-text text-muted">PNG, JPG, WebP, GIF or SVG · max 2 MB. Square or wide logos work best.</small>
                            @error('logo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>

                        <div class="text-center py-3">
                            <div class="mx-auto mb-2 d-flex align-items-center justify-content-center bg-dark rounded"
                                 style="width:140px;height:140px;overflow:hidden;border:1px solid rgba(255,255,255,.12);">
                                <img id="logoPreview"
                                     src="{{ $logoUrl ?: '' }}"
                                     alt="Logo preview"
                                     style="max-width:100%;max-height:100%;object-fit:contain;{{ $logoUrl ? '' : 'display:none;' }}">
                                <i id="logoPlaceholder" class="fas fa-ticket-alt fa-3x text-muted" style="{{ $logoUrl ? 'display:none;' : '' }}"></i>
                            </div>
                            @if($logoPath)
                                <div class="text-muted small"><code>{{ $logoPath }}</code></div>
                            @endif
                        </div>
                    </div>
                    <div class="card-footer d-flex flex-wrap" style="gap:.5rem;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save mr-1"></i> Save logo
                        </button>
                        @if($logoPath && str_contains($logoPath, 'images/branding/'))
                            <button type="submit"
                                    form="remove-logo-form"
                                    class="btn btn-outline-danger"
                                    onclick="return confirm('Remove the custom logo?');">
                                <i class="fas fa-trash-alt mr-1"></i> Remove custom logo
                            </button>
                        @endif
                    </div>
                </form>
                @if($logoPath && str_contains($logoPath, 'images/branding/'))
                    <form id="remove-logo-form" method="POST" action="{{ route('super-admin.branding.destroy') }}" class="d-none">
                        @csrf
                        @method('DELETE')
                    </form>
                @endif
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card card-outline card-secondary">
                <div class="card-header">
                    <h3 class="card-title mb-0">Where it appears</h3>
                </div>
                <div class="card-body small text-muted">
                    <ul class="mb-0 pl-3">
                        <li>Sign-in / login page</li>
                        <li>Organization registration</li>
                        <li>Admin, agent &amp; super-admin sidebar</li>
                        <li>Telegram Mini App top bar</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    function previewLogo(input) {
        var preview = document.getElementById('logoPreview');
        var placeholder = document.getElementById('logoPlaceholder');
        var label = input.nextElementSibling;
        if (label && input.files && input.files[0]) {
            label.textContent = input.files[0].name;
        }
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
                placeholder.style.display = 'none';
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    </script>
    @endpush
</x-app-layout>
