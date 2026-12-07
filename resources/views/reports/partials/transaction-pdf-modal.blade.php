@php
    $tipeTransaksi = ['kasir' => 'penjualan', 'pembelian' => 'pembelian', 'pemakaian' => 'pemakaian', 'produksi' => 'produksi'][$jenis];
    $barangLaporan = $jenis === 'kasir'
        ? collect()
        : \App\Models\Barang::query()
            ->join('transaksi_detail', 'transaksi_detail.barang_id', '=', 'barang.id')
            ->join('transaksi', 'transaksi.id', '=', 'transaksi_detail.transaksi_id')
            ->where('transaksi.jenis_transaksi', $tipeTransaksi)
            ->where('transaksi.status', 'aktif')
            ->distinct()->orderBy('barang.nama_barang')
            ->get(['barang.id', 'barang.nama_barang']);
@endphp

<div class="modal fade" id="modal-laporan-pdf" tabindex="-1" role="dialog" aria-labelledby="judul-laporan-pdf" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="GET" action="{{ route('reports.pdf', [], false) }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="judul-laporan-pdf">Cetak PDF Laporan {{ ucfirst($jenis) }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="jenis" value="{{ $jenis }}">
                    <input type="hidden" name="sumber" value="transaksi">
                    @if ($jenis === 'kasir')
                        <div class="form-group">
                            <label for="pdf-format">Jenis PDF</label>
                            <select id="pdf-format" name="format" class="form-control" required>
                                <option value="laporan">Laporan penjualan</option>
                                <option value="invoice">Invoice customer</option>
                            </select>
                        </div>
                    @endif
                    <div class="form-group">
                        <label for="pdf-tanggal-dari">Tanggal dari</label>
                        <input id="pdf-tanggal-dari" name="tanggal_dari" type="date" class="form-control" value="{{ request('tanggal_dari') }}">
                    </div>
                    <div class="form-group">
                        <label for="pdf-tanggal-sampai">Tanggal sampai</label>
                        <input id="pdf-tanggal-sampai" name="tanggal_sampai" type="date" class="form-control" value="{{ request('tanggal_sampai') }}">
                    </div>
                    @if ($jenis === 'kasir')
                        <div class="form-group" id="pdf-customer-group">
                            <label for="pdf-pelanggan">Pelanggan</label>
                            <select id="pdf-pelanggan" name="customer_id" class="form-control">
                                <option value="">Semua pelanggan</option>
                            </select>
                        </div>
                    @endif
                    <div class="form-group">
                        <label for="pdf-barang">{{ $jenis === 'kasir' ? 'Sub Barang' : 'Barang' }}</label>
                        <select id="pdf-barang" name="{{ $jenis === 'kasir' ? 'sub_barang_id' : 'barang_id' }}" class="form-control" @disabled($jenis === 'kasir')>
                            <option value="">{{ $jenis === 'kasir' ? 'Pilih pelanggan terlebih dahulu' : 'Semua barang' }}</option>
                            @foreach ($barangLaporan as $barang)
                                <option value="{{ $barang->id }}">{{ $barang->nama_barang }}</option>
                            @endforeach
                        </select>
                    </div>
                    <small class="text-muted">Kosongkan filter untuk mencetak seluruh transaksi {{ $jenis }}.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-file-pdf"></i> Unduh PDF</button>
                </div>
            </form>
        </div>
    </div>
</div>
@if ($jenis === 'kasir')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = $('#modal-laporan-pdf');
            const customer = $('#pdf-pelanggan');
            const barang = $('#pdf-barang');
            const format = $('#pdf-format');
            const customerGroup = $('#pdf-customer-group');
            let barangRequest;

            function syncPdfFormat() {
                const invoice = format.val() === 'invoice';
                customerGroup.toggle(invoice);
                customer.prop('required', invoice);
                if (invoice) barang.val(null).trigger('change').prop('disabled', true);
                else barang.prop('disabled', !customer.val());
            }

            function dropdownOptions(filter, placeholder) {
                return {
                    theme: 'bootstrap4',
                    dropdownParent: modal,
                    width: '100%',
                    placeholder: placeholder,
                    allowClear: true,
                    language: {
                        searching: () => 'Mencari...',
                        loadingMore: () => 'Memuat pilihan berikutnya...',
                        noResults: () => 'Data tidak ditemukan',
                        errorLoading: () => 'Gagal memuat data. Silakan coba lagi.',
                    },
                    ajax: {
                        url: @json(route('reports.kasir.filter-options', [], false)),
                        dataType: 'json',
                        delay: 300,
                        data: params => ({
                            filter: filter,
                            search: params.term || '',
                            page: params.page || 1,
                            customer_id: filter === 'sub_barang' ? customer.val() : undefined,
                        }),
                        transport: function (params, success, failure) {
                            const request = $.ajax(params);
                            if (filter === 'sub_barang') barangRequest = request;
                            request.then(success, failure);
                            return request;
                        },
                    },
                };
            }

            customer.select2(dropdownOptions('customer', 'Semua pelanggan'));
            barang.select2(dropdownOptions('sub_barang', 'Pilih pelanggan terlebih dahulu'));
            format.on('change', syncPdfFormat);
            syncPdfFormat();
            customer.on('change', function () {
                if (barangRequest) barangRequest.abort();
                barang.select2('close');
                barang.select2('destroy');
                barang.empty().append(new Option('', '')).prop('disabled', !this.value || format.val() === 'invoice');
                barang.select2(dropdownOptions('sub_barang', this.value
                    ? 'Semua sub barang pelanggan ini' : 'Pilih pelanggan terlebih dahulu'));
            });
        });
    </script>
@endif
