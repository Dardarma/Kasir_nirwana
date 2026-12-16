@extends('layouts.app')
@section('content')
    <div class="card">
        <div class="card-header">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <h3 class="card-title mb-0">
                        Data Transaksi Kasir
                    </h3>
                </div>
                <div class="col-md-8">
                    <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
                        <!-- Form Search & Pagination -->
                        <form method="GET" action="/kasir/list" class="d-flex align-items-center gap-2">

                            <!-- Show entries -->
                            <div class="input-group input-group-sm mx-1" style="width: 80px;">
                                <select class="custom-select" name="paginate" onchange="this.form.submit()">
                                    <option value="10" {{ request('paginate') == 10 ? 'selected' : '' }}>10</option>
                                    <option value="25" {{ request('paginate') == 25 ? 'selected' : '' }}>25</option>
                                    <option value="50" {{ request('paginate') == 50 ? 'selected' : '' }}>50</option>
                                    <option value="100" {{ request('paginate') == 100 ? 'selected' : '' }}>100</option>
                                </select>
                            </div>

                            {{-- filter date range --}}
                            @include('transactions.partials.date-range-filter')

                            <!-- Search -->
                            <div class="input-group input-group-sm" style="width: 200px;">
                                <input type="text" name="table_search" class="form-control"
                                    placeholder="Cari transaksi..." value="{{ request('table_search') }}">
                                <div class="input-group-append">
                                    <button type="submit" class="btn btn-default">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </form>

                        <button type="button" class="btn btn-danger btn-sm mx-1" data-toggle="modal" data-target="#modal-laporan-pdf"><i class="fas fa-file-pdf"></i> Cetak PDF</button>
                        <!-- Add Button -->
                        <a href="/kasir" class="btn btn-primary btn-sm mx-1">
                            Transaksi Baru
                        </a>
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
                                <th style="min-width: 150px; white-space: nowrap;">Kode Transaksi</th>
                                <th style="min-width: 80px; white-space: nowrap;">Nama Customer</th>
                                <th style="min-width: 100px; white-space: nowrap;">Tanggal</th>
                                <th style="min-width: 80px; white-space: nowrap;">Total</th>
                                <th style="min-width: 80px; white-space: nowrap;">Status</th>
                                <th style="min-width: 120px; white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if (count($transaksi) == 0)
                                <tr>
                                    <td colspan="6" class="text-center">Data not found</td>
                                </tr>
                            @endif
                            @foreach ($transaksi as $key => $item)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $key + 1 }}</td>
                                    <td style="white-space: nowrap;">{{ $item->kode_transaksi }}</td>
                                    <td style="white-space: nowrap;">{{ $item->customerData?->name ?? $item->customer }}</td>
                                    <td style="white-space: nowrap;">{{ $item->tanggal }}</td>
                                    <td
                                        style="white-space: nowrap; max-width: 300px; overflow: hidden; text-overflow: ellipsis;">
                                        {{ format_rupiah($item->total_bayar) }}</td>
                                    <td style="white-space: nowrap;">
                                        <span class="badge"
                                            style="background-color: {{ $item->status_pembayaran == 'lunas' ? 'green' : 'red' }}; width: auto; height: 20px; display: inline-block; border-radius: 4px; color: white;">
                                            {{ $item->status_pembayaran }}
                                        </span>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <a class="btn btn-info btn-sm btn-detail" data-toggle="modal" data-target="#detail"
                                            data-id="{{ $item->id }}"
                                            @if (auth()->user()->hasPermission('kasir.delete'))
                                                data-delete-url="{{ route('kasir.destroy', $item->id, false) }}"
                                                data-delete-code="{{ $item->kode_transaksi }}"
                                            @endif
                                        ><small>Detail</small></a>
                                        @if (auth()->user()->hasPermission('kasir.update'))
                                            <a class="btn btn-warning btn-sm" href="{{ route('kasir.edit', array_merge(request()->query(), ['id' => $item->id]), false) }}">Edit</a>
                                        @endif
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
                <p>Showing {{ $transaksi->firstItem() }} to {{ $transaksi->lastItem() }} of {{ $transaksi->total() }}
                    entries</p>
            </div>
            <div class="col-auto m-2">
                {{ $transaksi->appends(request()->query())->links() }}
            </div>
        </div>
    </div>
    </div>


    @include('kasir.partials.detail-modal')
    @include('reports.partials.transaction-pdf-modal', ['jenis' => 'kasir'])
@endsection
@section('script')
    <script>
        $(document).ready(function() {
            $('.btn-detail').on('click', function() {
                var id = $(this).data('id');


                // Set transaksi ID ke button update pembayaran & cetak struk
                $('#btn-update-bayar').data('transaksi-id', id);
                $('#btn-detail-cetak-struk').data('transaksi-id', id);
                if (!@json((bool) config('thermal_print.enabled'))) {
                    $('#btn-detail-cetak-struk').attr('href', '/kasir/' + id + '/nota');
                }
                $('#btn-detail-cetak-invoice').attr('href', '/kasir/' + id + '/nota?format=invoice');

                $.ajax({
                    url: '/kasir/' + id + '/detail',
                    type: 'GET',
                    beforeSend: function() {
                        $('#detail-items').html(
                            '<tr><td colspan="6" class="text-center">Loading...</td></tr>');
                        $('#detail-customer-bayar-input').prop('disabled', true);
                        $('#btn-update-bayar').prop('disabled', true).data('locked', true)
                            .text('Memuat...');
                    },
                    success: function(response) {

                        // Kosongkan tbody
                        $('#detail-items').empty();

                        if (response.status === 'success' && response.data) {
                            // Loop data detail
                            $.each(response.data, function(index, item) {
                                $('#detail-items').append(`
                                    <tr>
                                        <td>${index + 1}</td>
                                        <td>${escapeHtmlText(item.nama_barang)}</td>
                                        <td>${formatJumlah(item.jumlah)}</td>
                                        <td>${escapeHtmlText(item.satuan)}</td>
                                        <td>Rp ${formatRupiah(item.harga_satuan)}</td>
                                        <td>Rp ${formatRupiah(item.subtotal)}</td>
                                    </tr>
                                `);
                            });

                            // Tampilkan total bayar
                            $('#detail-total').text('Rp ' + formatRupiah(response.transaksi
                                .total_bayar));

                            // Populate informasi transaksi
                            $('#detail-kode').text(response.transaksi.kode_transaksi);
                            $('#detail-customer').text(response.transaksi.customer);
                            $('#detail-tanggal').text(new Date(response.transaksi.tanggal)
                                .toLocaleDateString('id-ID'));
                            $('#detail-status').html('<span class="badge ' +
                                (response.transaksi.status_pembayaran === 'lunas' ?
                                    'badge-success' : 'badge-danger') +
                                '">' + response.transaksi.status_pembayaran + '</span>');
                            if (response.transaksi.tanggal_pembayaran && response.transaksi
                                .tanggal_pembayaran !== null) {
                                $('#detail-tanggal-pembayaran').text(new Date(response.transaksi
                                        .tanggal_pembayaran)
                                    .toLocaleDateString('id-ID'));
                            } else {
                                $('#detail-tanggal-pembayaran').text('-');
                            }
                            $('#detail-metode-pembayaran').text(
                                response.transaksi.metode_pembayaran || '-');

                            // Debug: log semua data transaksi

                            // Populate customer bayar input
                            $('#detail-customer-bayar-input').val(response.transaksi
                                .customer_bayar || 0);

                            const pembayaranLunas = response.transaksi.status_pembayaran ===
                                'lunas';
                            $('#detail-customer-bayar-input').prop('disabled',
                                pembayaranLunas);
                            $('#btn-update-bayar')
                                .prop('disabled', pembayaranLunas)
                                .data('locked', pembayaranLunas)
                                .toggleClass('btn-success', !pembayaranLunas)
                                .toggleClass('btn-secondary', pembayaranLunas)
                                .text(pembayaranLunas ? 'Pembayaran Lunas' :
                                    'Update Pembayaran');

                        } else {
                            $('#detail-items').html(
                                '<tr><td colspan="6" class="text-center">Tidak ada data detail</td></tr>'
                            );
                        }
                    },
                    error: function(xhr, status, error) {
                        $('#btn-update-bayar').prop('disabled', true).data('locked', true)
                            .text('Update Pembayaran');
                        $('#detail-items').html(
                            '<tr><td colspan="6" class="text-center text-danger">Gagal mengambil data detail: ' +
                            escapeHtmlText(error) + '</td></tr>');
                    }
                });
            });

            // Fungsi format rupiah
            function formatRupiah(angka) {
                return parseFloat(angka).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
            }

            // Handle cetak struk thermal (hanya aktif jika THERMAL_PRINT_ENABLED=true)
            if (@json((bool) config('thermal_print.enabled'))) {
                $('#btn-detail-cetak-struk').on('click', function() {
                    var btn = $(this);
                    var transaksiId = btn.data('transaksi-id');
                    if (!transaksiId) {
                        alert('ID transaksi tidak ditemukan!');
                        return;
                    }

                    $.ajax({
                        url: '/kasir/' + transaksiId + '/nota',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            _token: $('meta[name="csrf-token"]').attr('content')
                        },
                        beforeSend: function() {
                            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Mencetak...');
                        },
                        success: function(response) {
                            alert(response.message || 'Struk masuk antrean cetak thermal.');
                        },
                        error: function(xhr, status, error) {
                            alert('Gagal mengirim antrean cetak struk: ' + (xhr.responseJSON?.message || error));
                        },
                        complete: function() {
                            btn.prop('disabled', false).html('<i class="fas fa-receipt mr-1"></i> Cetak Struk');
                        }
                    });
                });
            }

            // Handle update pembayaran
            $('#btn-update-bayar').on('click', function() {
                if ($(this).data('locked')) {
                    return;
                }

                var transaksiId = $(this).data('transaksi-id');
                var customerBayar = $('#detail-customer-bayar-input').val();

                if (!transaksiId) {
                    alert('ID transaksi tidak ditemukan!');
                    return;
                }

                if (!customerBayar || parseFloat(customerBayar) < 0) {
                    alert('Silakan masukkan jumlah bayar yang valid!');
                    return;
                }

                $.ajax({
                    url: '/kasir/edit/' + transaksiId,
                    type: 'PUT',
                    data: {
                        customer_bayar: customerBayar,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    beforeSend: function() {
                        $('#btn-update-bayar').prop('disabled', true).text('Updating...');
                    },
                    success: function(response) {
                        alert('Pembayaran berhasil diupdate!');
                        $('#detail').modal('hide');
                        location.reload(); // Reload halaman untuk refresh data
                    },
                    error: function(xhr, status, error) {
                        alert('Gagal update pembayaran: ' + (xhr.responseJSON?.message ||
                            error));
                    },
                    complete: function() {
                        if (!$('#btn-update-bayar').data('locked')) {
                            $('#btn-update-bayar').prop('disabled', false).text(
                                'Update Pembayaran');
                        }
                    }
                });
            });
        });

    </script>
    @include('transactions.partials.delete-script')
@endsection
