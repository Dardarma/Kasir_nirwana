@extends('layouts.app')
@section('content-header')
<h2>
    {{ $judul ?? 'STOK' }}
</h2>
@endsection
@section('content')
 <div class="card mt-4">
                <div class="card-header">
                    <div class="row align-items-center">

                        <div class="col-12 col-md">
                            <div class="d-flex flex-wrap justify-content-md-end align-items-center gap-2">
                                
                                <form method="GET" action="{{ $formAction ?? route('stok.produksi', [], false) }}" class="d-flex flex-wrap align-items-center gap-2">
                                    <div class="input-group input-group-sm mx-1" style="width: 80px;">
                                        <select class="custom-select" name="paginate" onchange="this.form.submit()">
                                            <option value="10" {{ request('paginate') == 10 ? 'selected' : '' }}>10</option>
                                            <option value="25" {{ request('paginate') == 25 ? 'selected' : '' }}>25</option>
                                            <option value="50" {{ request('paginate') == 50 ? 'selected' : '' }}>50</option>
                                            <option value="100" {{ request('paginate') == 100 ? 'selected' : '' }}>100</option>
                                        </select>
                                    </div>

                                    <div class="input-group input-group-sm mx-1" style="width: 150px;">
                                        <input type="text" name="table_search" class="form-control" placeholder="Search" value="{{ request('table_search') }}">
                                        <div class="input-group-append">
                                            <button type="submit" class="btn btn-default">
                                                <i class="fas fa-search"></i>
                                            </button>
                                        </div>
                                    </div>
                                </form>
                    
                            </div>
                        </div>
                    </div>
                </div>
                
                

                <div class="card-body">  
                    <div class="table-responsive">
                        <div class="table-wrapper" style="overflow-x: auto; border-radius: 10px;">
                            <table id="data" class="table table-bordered table-hover" style="border-radius: 10px; min-width: 900px;">
                              <thead style="background-color: #578FCA; color: white;">
                                <tr>
                                    <th style="min-width: 60px; white-space: nowrap;">No</th>
                                    <th style="min-width: 150px; white-space: nowrap;">Nama Barang</th>
                                    <th style="min-width: 80px; white-space: nowrap;">Kategori</th>
                                    <th style="min-width: 100px; white-space: nowrap;">Sub Kategori</th>
                                    <th style="min-width: 80px; white-space: nowrap;">Stok</th>
                                    <th style="min-width: 120px; white-space: nowrap;">Satuan</th>
                                    <th style="min-width: 90px; white-space: nowrap;">Aksi</th>
                                </tr>
                            </thead>
                        <tbody>
                            @if(count($stok) == 0)
                                <tr>
                                    <td colspan="7" class="text-center">Data not found</td>
                                </tr>
                            @endif
                            @foreach ($stok as $key => $item)
                                @php
                                    $satuanDasar = $konversiStok[$item->satuan]['dasar'] ?? $item->satuan;
                                    $pilihanSatuan = array_filter($konversiStok, fn ($unit) => $unit['dasar'] === $satuanDasar && $unit['faktor'] > 0);
                                    $satuanDefault = isset($pilihanSatuan[$item->satuan]) ? $item->satuan : $satuanDasar;
                                    $faktorDefault = $pilihanSatuan[$satuanDefault]['faktor'] ?? 1;
                                @endphp
                                <tr>
                                    <td style="white-space: nowrap;">{{ $key + 1 }}</td>
                                    <td style="white-space: nowrap;">{{ $item->nama_barang }}</td>
                                    <td style="white-space: nowrap;">{{ ucfirst($item->kategori) }}</td>
                                    <td style="white-space: nowrap;">{{ str_replace('_', ' ', ucfirst($item->sub_kategori)) }}</td>
                                    <td style="white-space: nowrap; max-width: 300px; overflow: hidden; text-overflow: ellipsis;">
                                        <span data-stok-jumlah>{{ format_jumlah($item->stok / $faktorDefault) }}</span>
                                    </td>
                                    <td>
                                        <select class="custom-select custom-select-sm stok-satuan"
                                            aria-label="Satuan stok {{ $item->nama_barang }}"
                                            data-stok="{{ $item->stok }}">
                                            @forelse ($pilihanSatuan as $nama => $unit)
                                                <option value="{{ $nama }}" data-faktor="{{ $unit['faktor'] }}"
                                                    @selected($nama === $satuanDefault)>{{ $nama }}</option>
                                            @empty
                                                <option value="{{ $satuanDasar }}" data-faktor="1">{{ $satuanDasar }}</option>
                                            @endforelse
                                        </select>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <button type="button"
                                            class="btn btn-info btn-sm btn-stok-detail"
                                            data-toggle="modal"
                                            data-target="#stok-detail-modal"
                                            data-url="{{ route('stok.detail', $item->id, false) }}"
                                            data-nama="{{ $item->nama_barang }}">
                                            <small>Detail</small>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                    </div>
                </div>
                <div class="row justify-content-end">
                    <div class="col-auto m-2">
                        <p>Showing {{ $stok->firstItem() }} to {{ $stok->lastItem() }} of {{ $stok->total() }} entries</p>
                    </div>
                    <div class="col-auto m-2">
                        {{$stok->links()}}
                    </div>
                </div>
                </div>
            </div>

@include('stok.partials.detail-modal')
@endsection
@section('script')
    <script>
        function formatRupiahStok(value) {
            return Number(value || 0).toLocaleString('id-ID', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0,
            });
        }

        function formatTanggalStok(value) {
            if (!value) return '-';
            const parts = String(value).slice(0, 10).split('-');
            return parts.length === 3 ? `${parts[2]}-${parts[1]}-${parts[0]}` : value;
        }

        function labelSubKategori(value) {
            if (!value) return '-';
            return String(value).replace(/_/g, ' ').replace(/^\w/, c => c.toUpperCase());
        }

        function badgeJenisTransaksi(jenis) {
            const colors = {
                pembelian: 'badge-success',
                produksi: 'badge-primary',
                penjualan: 'badge-danger',
                pemakaian: 'badge-warning',
            };
            const cls = colors[jenis] || 'badge-secondary';
            const label = jenis ? String(jenis).replace(/^\w/, c => c.toUpperCase()) : '-';
            return `<span class="badge ${cls}">${escapeHtmlText(label)}</span>`;
        }

        document.querySelectorAll('.stok-satuan').forEach(select => {
            select.addEventListener('change', function () {
                const faktor = Number(this.selectedOptions[0].dataset.faktor);
                this.closest('tr').querySelector('[data-stok-jumlah]').textContent =
                    formatJumlah(Number(this.dataset.stok) / faktor);
            });
        });

        document.querySelectorAll('.btn-stok-detail').forEach(button => {
            button.addEventListener('click', async function () {
                const tbody = document.getElementById('stok-detail-items');
                const customerCol = document.getElementById('stok-detail-customer-col');
                document.getElementById('stok-detail-nama').textContent = this.dataset.nama || '-';
                document.getElementById('stok-detail-kategori').textContent = '-';
                document.getElementById('stok-detail-sub-kategori').textContent = '-';
                document.getElementById('stok-detail-satuan').textContent = '-';
                customerCol.hidden = true;
                tbody.innerHTML = '<tr><td colspan="8" class="text-center">Memuat data...</td></tr>';

                try {
                    const response = await fetch(this.dataset.url, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const result = await response.json();
                    if (!response.ok || result.status !== 'success') {
                        throw new Error(result.message || 'Gagal memuat detail stok.');
                    }

                    const barang = result.barang || {};
                    const showCustomer = Boolean(result.show_customer);
                    const colCount = showCustomer ? 9 : 8;

                    document.getElementById('stok-detail-nama').textContent = barang.nama_barang || '-';
                    document.getElementById('stok-detail-kategori').textContent = barang.kategori
                        ? barang.kategori.replace(/^\w/, c => c.toUpperCase())
                        : '-';
                    document.getElementById('stok-detail-sub-kategori').textContent = labelSubKategori(barang.sub_kategori);
                    document.getElementById('stok-detail-satuan').textContent = barang.satuan || '-';
                    customerCol.hidden = !showCustomer;

                    if (!Array.isArray(result.data) || result.data.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="${colCount}" class="text-center text-muted">Belum ada transaksi untuk barang ini.</td></tr>`;
                        return;
                    }

                    tbody.innerHTML = result.data.map(item => {
                        const isMasuk = item.jenis_transaksi === 'pembelian' || item.jenis_transaksi === 'produksi';
                        const sign = isMasuk ? '+' : '-';
                        const qtyClass = isMasuk ? 'text-success font-weight-bold' : 'text-danger font-weight-bold';
                        const customerCell = showCustomer
                            ? `<td style="white-space: nowrap;">${escapeHtmlText(item.customer || '-')}</td>`
                            : '';
                        const actionCell = item.edit_url
                            ? `<a href="${escapeHtmlText(item.edit_url)}" class="btn btn-warning btn-sm">Edit</a>`
                            : '<span class="text-muted">-</span>';

                        return `
                            <tr>
                                <td style="white-space: nowrap;">${escapeHtmlText(item.kode_transaksi || '-')}</td>
                                <td style="white-space: nowrap;">${escapeHtmlText(formatTanggalStok(item.tanggal))}</td>
                                <td style="white-space: nowrap;">${badgeJenisTransaksi(item.jenis_transaksi)}</td>
                                ${customerCell}
                                <td style="white-space: nowrap;" class="${qtyClass}">${sign}${formatJumlah(item.jumlah)}</td>
                                <td style="white-space: nowrap;">${escapeHtmlText(item.satuan || '-')}</td>
                                <td style="white-space: nowrap;">Rp ${formatRupiahStok(item.harga_satuan)}</td>
                                <td style="white-space: nowrap;">Rp ${formatRupiahStok(item.subtotal)}</td>
                                <td style="white-space: nowrap;">${actionCell}</td>
                            </tr>
                        `;
                    }).join('');
                } catch (error) {
                    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger">${escapeHtmlText(error.message || 'Gagal memuat detail stok.')}</td></tr>`;
                }
            });
        });
    </script>
@endsection
