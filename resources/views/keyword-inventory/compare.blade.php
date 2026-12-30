@extends('layouts.app')

@php
    $own = is_array($comparison->own_crawl_data) ? $comparison->own_crawl_data : [];
    $comps = is_array($comparison->competitor_crawl_data) ? $comparison->competitor_crawl_data : [];
    $signals = is_array($comparison->comparison_signals) ? $comparison->comparison_signals : [];
    $ai = is_array($comparison->ai_analysis) ? $comparison->ai_analysis : [];
@endphp

@section('title', 'Compare Pages — '.$item->keyword)
@section('breadcrumb', 'SEO TRACKER / Keyword Inventory / '.$item->keyword.' / Compare')
@section('page_title', 'Compare Pages — '.$item->keyword)

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div class="min-w-0">
            <div class="mb-1">
                <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'compare']) }}" class="small text-muted text-decoration-none">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Keyword Detail
                </a>
            </div>
            <h2 class="h4 fw-bold mb-1">Perbandingan Halaman: {{ $item->keyword }}</h2>
            <p class="small text-muted mb-0">
                Data dikumpulkan dari crawling publik aman. Sinyal perbedaan ini merupakan petunjuk berbasis data, bukan pembuktian pasti faktor ranking Google.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('keyword-inventory.compare.export', [$item, $comparison]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Export Comparison Report</span>
            </a>
            @if ($canMutate)
                <form method="POST" action="{{ route('keyword-inventory.compare.ai', [$item, $comparison]) }}" data-submit-lock>
                    @csrf
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menganalisis AI...">
                        <i class="bi bi-stars" aria-hidden="true"></i>
                        <span>{{ ($ai['status'] ?? null) === 'completed' ? 'Regenerate Analysis' : 'Generate Analysis' }}</span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- 1. COMPARISON OVERVIEW & SEO TECHNICAL TABLE --}}
    <x-nb.card title="Comparison Overview &amp; Technical SEO Signals" subtitle="Nilai yang tidak dapat diakses ditampilkan jujur sebagai Could Not Be Crawled / Not Detected / Not Available." class="mb-4">
        <div class="table-responsive">
            <table class="table table-bordered align-top mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 18%;">Aspek</th>
                        <th>
                            <div class="fw-bold text-primary">Artikel Saya</div>
                            <div class="text-muted text-break fw-normal">{{ $own['url'] ?? $comparison->own_url }}</div>
                        </th>
                        @foreach ($comps as $idx => $c)
                            <th>
                                <div class="fw-bold">Kompetitor #{{ $idx + 1 }} ({{ $c['domain'] ?? '—' }})</div>
                                <div class="text-muted text-break fw-normal">{{ $c['url'] ?? '—' }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="fw-semibold">Crawl Status</td>
                        <td><x-nb.badge :variant="($own['crawl_status'] ?? '') === 'crawled' ? 'pass' : 'fail'">{{ $own['crawl_status_label'] ?? 'Not Available' }}</x-nb.badge></td>
                        @foreach ($comps as $c)
                            <td>
                                <x-nb.badge :variant="($c['crawl_status'] ?? '') === 'crawled' ? 'pass' : 'fail'">{{ $c['crawl_status_label'] ?? 'Not Available' }}</x-nb.badge>
                                @if (! empty($c['crawl_error']))
                                    <div class="text-muted mt-1">{{ $c['crawl_error'] }}</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Organic Position (Snapshot)</td>
                        <td class="fw-bold">{{ isset($own['organic_position']) && $own['organic_position'] ? '#'.$own['organic_position'] : 'Not Available' }}</td>
                        @foreach ($comps as $c)
                            <td class="fw-bold">{{ isset($c['organic_position']) && $c['organic_position'] ? '#'.$c['organic_position'] : 'Not Available' }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Page Title</td>
                        <td>{{ $own['title'] ?? 'Not Detected' }}</td>
                        @foreach ($comps as $c)
                            <td>{{ $c['title'] ?? (($c['crawl_status'] ?? '') === 'crawled' ? 'Not Detected' : 'Could Not Be Crawled') }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Meta Description</td>
                        <td>{{ $own['meta_description'] ?? 'Not Detected' }}</td>
                        @foreach ($comps as $c)
                            <td>{{ $c['meta_description'] ?? (($c['crawl_status'] ?? '') === 'crawled' ? 'Not Detected' : 'Could Not Be Crawled') }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">H1</td>
                        <td>{{ $own['h1'] ?? 'Not Detected' }}</td>
                        @foreach ($comps as $c)
                            <td>{{ $c['h1'] ?? (($c['crawl_status'] ?? '') === 'crawled' ? 'Not Detected' : 'Could Not Be Crawled') }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">H2 Structure</td>
                        <td>
                            @if (! empty($own['h2']))
                                <div class="fw-semibold mb-1">{{ count($own['h2']) }} H2</div>
                                <ul class="mb-0 ps-3">
                                    @foreach (array_slice($own['h2'], 0, 8) as $h)<li>{{ $h }}</li>@endforeach
                                </ul>
                            @else
                                Not Detected
                            @endif
                        </td>
                        @foreach ($comps as $c)
                            <td>
                                @if (! empty($c['h2']))
                                    <div class="fw-semibold mb-1">{{ count($c['h2']) }} H2</div>
                                    <ul class="mb-0 ps-3">
                                        @foreach (array_slice($c['h2'], 0, 8) as $h)<li>{{ $h }}</li>@endforeach
                                    </ul>
                                @else
                                    {{ ($c['crawl_status'] ?? '') === 'crawled' ? 'Not Detected' : 'Could Not Be Crawled' }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Content Length (Est.)</td>
                        <td>{{ isset($own['word_count']) && $own['word_count'] !== null ? number_format((int) $own['word_count']).' kata' : 'Not Available' }}</td>
                        @foreach ($comps as $c)
                            <td>{{ isset($c['word_count']) && $c['word_count'] !== null ? number_format((int) $c['word_count']).' kata' : 'Not Available' }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Canonical / Robots</td>
                        <td class="text-break">
                            <div>Canonical: {{ $own['canonical'] ?? 'Not Detected' }}</div>
                            <div>Robots: {{ $own['robots'] ?? 'Not Available' }}</div>
                        </td>
                        @foreach ($comps as $c)
                            <td class="text-break">
                                <div>Canonical: {{ $c['canonical'] ?? 'Not Detected' }}</div>
                                <div>Robots: {{ $c['robots'] ?? 'Not Available' }}</div>
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Schema / FAQ / Updated</td>
                        <td>
                            <div>Schema: {{ ! empty($own['schema_types']) ? implode(', ', $own['schema_types']) : 'Not Detected' }}</div>
                            <div>FAQ: {{ ! empty($own['has_faq']) ? 'Terdeteksi' : 'Tidak Terdeteksi' }}</div>
                            <div>Last Updated: {{ $own['last_updated'] ?? 'Not Detected' }}</div>
                        </td>
                        @foreach ($comps as $c)
                            <td>
                                <div>Schema: {{ ! empty($c['schema_types']) ? implode(', ', $c['schema_types']) : 'Not Detected' }}</div>
                                <div>FAQ: {{ ! empty($c['has_faq']) ? 'Terdeteksi' : 'Tidak Terdeteksi' }}</div>
                                <div>Last Updated: {{ $c['last_updated'] ?? 'Not Detected' }}</div>
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="fw-semibold">Internal Links / Media Alt</td>
                        <td>
                            <div>Internal Links: {{ $own['internal_links_count'] ?? 'Not Available' }}</div>
                            <div>Gambar dengan Alt: {{ ($own['images_with_alt_count'] ?? '—').' / '.($own['images_count'] ?? '—') }}</div>
                        </td>
                        @foreach ($comps as $c)
                            <td>
                                <div>Internal Links: {{ $c['internal_links_count'] ?? 'Not Available' }}</div>
                                <div>Gambar dengan Alt: {{ ($c['images_with_alt_count'] ?? '—').' / '.($c['images_count'] ?? '—') }}</div>
                            </td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>
    </x-nb.card>

    {{-- 2. FACTUAL CONTENT GAP ANALYSIS --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <x-nb.card title="Yang Sudah Baik dari Artikel Saya" class="h-100">
                @if (empty($signals['strengths']))
                    <p class="small text-muted mb-0">Belum ada sinyal kekuatan yang terdeteksi dari crawling.</p>
                @else
                    <ul class="small mb-0 ps-3 d-flex flex-column gap-2">
                        @foreach ($signals['strengths'] as $s)
                            <li>{{ $s }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-6">
            <x-nb.card title="Potential Content Gap &amp; Kekurangan Dibanding Kompetitor" class="h-100">
                @if (empty($signals['gaps']))
                    <p class="small text-muted mb-0">Tidak terdeteksi gap struktural utama dibandingkan kompetitor yang berhasil di-crawl.</p>
                @else
                    <ul class="small mb-0 ps-3 d-flex flex-column gap-2">
                        @foreach ($signals['gaps'] as $g)
                            <li>{{ $g }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-nb.card>
        </div>
    </div>

    <x-nb.card title="Rekomendasi Tindakan (SEO Improvement Opportunity)" subtitle="Urutan prioritas berdasarkan Comparison Signal aktual — bukan klaim faktor ranking pasti." class="mb-4">
        @if (empty($signals['recommendations']))
            <p class="small text-muted mb-0">Tidak ada rekomendasi mendesak yang terdeteksi.</p>
        @else
            <div class="d-flex flex-column gap-2">
                @foreach ($signals['recommendations'] as $rec)
                    <div class="p-3 border rounded bg-light d-flex flex-wrap align-items-start justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="fw-bold small">{{ $rec['title'] ?? 'Perbaikan' }}</div>
                            <div class="small text-muted">{{ $rec['detail'] ?? '' }}</div>
                        </div>
                        <x-nb.badge :variant="($rec['priority'] ?? '') === 'Tinggi' ? 'fail' : (($rec['priority'] ?? '') === 'Sedang' ? 'warning' : 'neutral')">
                            Prioritas {{ $rec['priority'] ?? 'Sedang' }}
                        </x-nb.badge>
                    </div>
                @endforeach
            </div>
        @endif
    </x-nb.card>

    {{-- 3. SEPARATE AI-ASSISTED ANALYSIS --}}
    <x-nb.card title="AI-Assisted Analysis (Terpisah dari Fakta Crawling)" subtitle="Hanya mengacu pada data crawling aktual & URL sumber yang dibandingkan.">
        @if (($ai['status'] ?? 'not_generated') === 'completed')
            <p class="small mb-3">{{ $ai['summary'] ?? '' }}</p>
            @if (! empty($ai['recommendations']))
                <div class="d-flex flex-column gap-2 mb-3">
                    @foreach ($ai['recommendations'] as $rec)
                        @if (is_array($rec))
                            <div class="p-3 border rounded bg-white small">
                                <div class="fw-bold">[{{ $rec['priority'] ?? 'Sedang' }}] {{ $rec['action'] ?? '' }}</div>
                                <div class="text-muted">{{ $rec['reason'] ?? '' }}</div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
            <div class="small text-muted">
                <strong>Sumber URL dianalisis:</strong> {{ implode(' · ', (array) ($ai['source_urls'] ?? [])) }}
            </div>
        @elseif (($ai['status'] ?? null) === 'failed')
            <x-nb.alert variant="warning" title="Analisis AI Tidak Tersedia / Gagal">
                {{ $ai['error'] ?? 'Analisis AI gagal diproses. Anda dapat mencoba klik Generate Analysis kembali.' }}
            </x-nb.alert>
        @else
            <p class="small text-muted mb-0">
                Belum dibuat. Klik tombol <strong>Generate Analysis</strong> di pojok kanan atas untuk menghasilkan ringkasan &amp; rekomendasi AI berdasarkan data crawling di atas.
            </p>
        @endif
    </x-nb.card>
@endsection
