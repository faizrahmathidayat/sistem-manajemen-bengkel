@extends('layouts.app')
@section('title', 'Ubah Kategori')
@section('content')
    <div class="page-heading">
        <div class="page-heading-copy">
            <span class="page-icon"><i class="bi bi-tags"></i></span>
            <div>
                <p class="eyebrow mb-1">Kategori</p>
                <h1 class="h3 mb-1">Ubah Kategori</h1>
                <p class="text-muted mb-0">Perbarui nama atau status kategori ini.</p>
            </div>
        </div>
        <div class="heading-actions">
            <a href="{{ route('categories.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a>
        </div>
    </div>

    <form method="POST" action="{{ route('categories.update', $category) }}" class="panel">
        <div class="panel-header">
            <div>
                <h2 class="h5 mb-1 section-title"><i class="bi bi-tags"></i><span>Detail Kategori</span></h2>
                <p class="text-muted mb-0">Lengkapi data kategori di bawah ini.</p>
            </div>
        </div>
        @php($method = 'PUT')
        @include('categories._form')
    </form>
@endsection
