<div class="modal fade" id="stok-detail-modal" tabindex="-1" role="dialog" aria-labelledby="stokDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="stokDetailModalLabel">Detail Riwayat Stok</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td style="width: 140px;"><strong>Nama Barang:</strong></td>
                                <td id="stok-detail-nama">-</td>
                            </tr>
                            <tr>
                                <td><strong>Kategori:</strong></td>
                                <td id="stok-detail-kategori">-</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td style="width: 140px;"><strong>Sub Kategori:</strong></td>
                                <td id="stok-detail-sub-kategori">-</td>
                            </tr>
                            <tr>
                                <td><strong>Satuan Default:</strong></td>
                                <td id="stok-detail-satuan">-</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead style="background-color: #578FCA; color: white;">
                            <tr>
                                <th style="white-space: nowrap;">Kode Transaksi</th>
                                <th style="white-space: nowrap;">Tanggal</th>
                                <th style="white-space: nowrap;">Jenis Transaksi</th>
                                <th style="white-space: nowrap;" id="stok-detail-customer-col" hidden>Customer</th>
                                <th style="white-space: nowrap;">Jumlah</th>
                                <th style="white-space: nowrap;">Satuan</th>
                                <th style="white-space: nowrap;">Harga@</th>
                                <th style="white-space: nowrap;">Harga Total</th>
                                <th style="white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="stok-detail-items">
                            <tr>
                                <td colspan="8" class="text-center text-muted">Pilih barang untuk melihat detail.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
