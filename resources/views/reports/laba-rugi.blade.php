@extends('layouts.app')
@section('content-header')
    <h2>
        Laba Rugi
    </h2>
@endsection
@section('content')
    <div class="card mt-4">
        <div class="card-header">
            <div class="row align-items-center">

                <div class="col-12 col-md">
                    <div class="d-flex flex-wrap justify-content-md-end align-items-center gap-2">

                        <form method="GET" action="/laba-rugi" class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm mx-1" style="width: 80px;">
                                <select class="custom-select" name="paginate" onchange="this.form.submit()">
                                    <option value="10" {{ request('paginate') == 10 ? 'selected' : '' }}>10</option>
                                    <option value="25" {{ request('paginate') == 25 ? 'selected' : '' }}>25</option>
                                    <option value="50" {{ request('paginate') == 50 ? 'selected' : '' }}>50</option>
                                    <option value="100" {{ request('paginate') == 100 ? 'selected' : '' }}>100</option>
                                </select>
                            </div>

                            <div class="input-group input-group-sm mx-1" style="width: 150px;">
                                <input type="month" class="form-control" id="monthPicker" name="month"
                                       value="{{ $month ?? request('month', date('Y-m')) }}"
                                       onchange="this.form.submit()">
                            </div>
                        </form>

                    </div>
                </div>
            </div>
        </div>



        <div class="card-body">
            <div class="table-responsive">
                <div class="table-wrapper" style="overflow-x: auto; border-radius: 10px;">
                    <table id="data" class="table table-bordered table-hover"
                        style="border-radius: 10px; min-width: 900px;">
                        <thead style="background-color: #578FCA; color: white;">
                            <tr>
                                <th style="min-width: 60px; white-space: nowrap;">No</th>
                                <th style="min-width: 150px; white-space: nowrap;">Tanggal</th>
                                <th style="min-width: 80px; white-space: nowrap;">Utang</th>
                                <th style="min-width: 80px; white-space: nowrap;">Piutang</th>
                                <th style="min-width: 80px; white-space: nowrap;">Pemasukan</th>
                                <th style="min-width: 100px; white-space: nowrap;">Pengeluaran</th>
                                <th style="min-width: 80px; white-space: nowrap;">Laba/Rugi</th>
                                <th style="min-width: 90px; white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($data->isEmpty())
                                <tr>
                                    <td colspan="8" class="text-center">Data not found</td>
                                </tr>
                            @endif
                            @foreach ($data as $key => $item)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $data->firstItem() + $key }}</td>
                                    <td style="white-space: nowrap;">{{ $item->tanggal }}</td>
                                    <td style="white-space: nowrap;">Rp {{ number_format($item->hutang, 0, ',', '.') }}</td>
                                    <td style="white-space: nowrap;">Rp {{ number_format($item->piutang, 0, ',', '.') }}</td>
                                    <td style="white-space: nowrap;">Rp {{ number_format($item->pemasukan, 0, ',', '.') }}</td>
                                    <td style="white-space: nowrap;">Rp {{ number_format($item->pengeluaran, 0, ',', '.') }}</td>
                                    <td style="white-space: nowrap;">{{ $item->laba_rugi < 0 ? '-Rp ' . number_format(abs($item->laba_rugi), 0, ',', '.') : 'Rp ' . number_format($item->laba_rugi, 0, ',', '.') }}</td>
                                    <td style="white-space: nowrap;">
                                        <button type="button"
                                            class="btn btn-info btn-sm btn-laba-rugi-detail"
                                            data-toggle="modal"
                                            data-target="#laba-rugi-detail-modal"
                                            data-url="{{ route('stok.laba_rugi.detail', $item->tanggal, false) }}"
                                            data-tanggal="{{ $item->tanggal }}">
                                            <small>Detail</small>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="2" class="text-right">Total Bulan Ini</th>
                                <th>Rp {{ number_format($summary->hutang ?? 0, 0, ',', '.') }}</th>
                                <th>Rp {{ number_format($summary->piutang ?? 0, 0, ',', '.') }}</th>
                                <th>Rp {{ number_format($summary->pemasukan ?? 0, 0, ',', '.') }}</th>
                                <th>Rp {{ number_format($summary->pengeluaran ?? 0, 0, ',', '.') }}</th>
                                <th>{{ ($summary->laba_rugi ?? 0) < 0 ? '-Rp ' . number_format(abs($summary->laba_rugi), 0, ',', '.') : 'Rp ' . number_format($summary->laba_rugi ?? 0, 0, ',', '.') }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        <div class="row justify-content-end">
            <div class="col-auto m-2">
                @if ($data->total() > 0)
                    <p>Showing {{ $data->firstItem() }} to {{ $data->lastItem() }} of {{ $data->total() }} entries</p>
                @endif
            </div>
            <div class="col-auto m-2">
                {{ $data->links() }}
            </div>
        </div>
    </div>
    </div>

    @include('reports.partials.laba-rugi-detail-modal')
@endsection

@section('script')
    <script>
        function formatRupiahLabaRugi(value) {
            const amount = Number(value || 0);
            const formatted = Math.abs(amount).toLocaleString('id-ID', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0,
            });
            return amount < 0 ? `-Rp ${formatted}` : `Rp ${formatted}`;
        }

        function badgeJenisLabaRugi(jenis) {
            if (jenis === 'penjualan') {
                return '<span class="badge badge-primary">Penjualan</span>';
            }
            if (jenis === 'pembelian') {
                return '<span class="badge badge-warning">Pembelian</span>';
            }
            return `<span class="badge badge-secondary">${escapeHtmlText(jenis || '-')}</span>`;
        }

        function badgeStatusLabaRugi(status, selisih) {
            const nominal = Number(selisih || 0);
            const suffix = nominal > 0 ? ` <small class="text-muted">(${formatRupiahLabaRugi(nominal)})</small>` : '';
            if (status === 'lunas') {
                return '<span class="badge badge-success">Lunas</span>';
            }
            if (status === 'utang') {
                return `<span class="badge badge-danger">Utang</span>${suffix}`;
            }
            if (status === 'piutang') {
                return `<span class="badge badge-info">Piutang</span>${suffix}`;
            }
            return `<span class="badge badge-secondary">${escapeHtmlText(status || '-')}</span>`;
        }

        function badgeArusLabaRugi(arus) {
            if (arus === 'pemasukan') {
                return '<span class="badge badge-success">Pemasukan</span>';
            }
            if (arus === 'pengeluaran') {
                return '<span class="badge badge-danger">Pengeluaran</span>';
            }
            return `<span class="badge badge-secondary">${escapeHtmlText(arus || '-')}</span>`;
        }

        document.querySelectorAll('.btn-laba-rugi-detail').forEach(button => {
            button.addEventListener('click', async function () {
                const tbody = document.getElementById('lr-detail-items');
                document.getElementById('lr-detail-tanggal').textContent = this.dataset.tanggal || '-';
                document.getElementById('lr-detail-hutang').textContent = '-';
                document.getElementById('lr-detail-piutang').textContent = '-';
                document.getElementById('lr-detail-pemasukan').textContent = '-';
                document.getElementById('lr-detail-pengeluaran').textContent = '-';
                document.getElementById('lr-detail-laba-rugi').textContent = '-';
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">Memuat data...</td></tr>';

                try {
                    const response = await fetch(this.dataset.url, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const result = await response.json();
                    if (!response.ok || result.status !== 'success') {
                        throw new Error(result.message || 'Gagal memuat detail transaksi.');
                    }

                    const summary = result.summary || {};
                    document.getElementById('lr-detail-tanggal').textContent = result.tanggal || '-';
                    document.getElementById('lr-detail-hutang').textContent = formatRupiahLabaRugi(summary.hutang);
                    document.getElementById('lr-detail-piutang').textContent = formatRupiahLabaRugi(summary.piutang);
                    document.getElementById('lr-detail-pemasukan').textContent = formatRupiahLabaRugi(summary.pemasukan);
                    document.getElementById('lr-detail-pengeluaran').textContent = formatRupiahLabaRugi(summary.pengeluaran);
                    document.getElementById('lr-detail-laba-rugi').textContent = formatRupiahLabaRugi(summary.laba_rugi);

                    if (!Array.isArray(result.data) || result.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">Tidak ada transaksi pada tanggal ini.</td></tr>';
                        return;
                    }

                    tbody.innerHTML = result.data.map(item => {
                        const actionButton = item.detail_url
                            ? `<a href="${escapeHtmlText(item.detail_url)}" class="btn btn-primary btn-sm"><i class="fas fa-external-link-alt mr-1"></i>Lihat</a>`
                            : '<span class="text-muted">-</span>';

                        return `
                            <tr>
                                <td style="white-space: nowrap;">
                                    <div>${escapeHtmlText(item.tanggal || '-')}</div>
                                    <small class="text-muted">${escapeHtmlText(item.kode_transaksi || '')}</small>
                                </td>
                                <td style="white-space: nowrap;">${badgeJenisLabaRugi(item.jenis_transaksi)}</td>
                                <td style="white-space: nowrap;">${badgeStatusLabaRugi(item.status, item.nominal_selisih)}</td>
                                <td style="white-space: nowrap;">${badgeArusLabaRugi(item.arus)}</td>
                                <td style="white-space: nowrap;" class="font-weight-bold ${item.arus === 'pemasukan' ? 'text-success' : 'text-danger'}">
                                    ${formatRupiahLabaRugi(item.total)}
                                </td>
                                <td style="white-space: nowrap;">${actionButton}</td>
                            </tr>
                        `;
                    }).join('');
                } catch (error) {
                    tbody.innerHTML = `<tr><td colspan="6" class="text-center text-danger">${escapeHtmlText(error.message || 'Gagal memuat detail transaksi.')}</td></tr>`;
                }
            });
        });
    </script>
@endsection
