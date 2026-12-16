<div class="modal fade" id="laba-rugi-detail-modal" tabindex="-1" role="dialog" aria-labelledby="labaRugiDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="labaRugiDetailModalLabel">Detail Transaksi Laba Rugi</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td style="width: 140px;"><strong>Tanggal:</strong></td>
                                <td id="lr-detail-tanggal">-</td>
                            </tr>
                            <tr>
                                <td><strong>Utang:</strong></td>
                                <td id="lr-detail-hutang">-</td>
                            </tr>
                            <tr>
                                <td><strong>Piutang:</strong></td>
                                <td id="lr-detail-piutang">-</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td style="width: 140px;"><strong>Pemasukan:</strong></td>
                                <td id="lr-detail-pemasukan">-</td>
                            </tr>
                            <tr>
                                <td><strong>Pengeluaran:</strong></td>
                                <td id="lr-detail-pengeluaran">-</td>
                            </tr>
                            <tr>
                                <td><strong>Laba/Rugi:</strong></td>
                                <td id="lr-detail-laba-rugi">-</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead style="background-color: #578FCA; color: white;">
                            <tr>
                                <th style="white-space: nowrap;">Tanggal</th>
                                <th style="white-space: nowrap;">Jenis Transaksi</th>
                                <th style="white-space: nowrap;">Status</th>
                                <th style="white-space: nowrap;">Pengeluaran / Pemasukan</th>
                                <th style="white-space: nowrap;">Total</th>
                                <th style="white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="lr-detail-items">
                            <tr>
                                <td colspan="6" class="text-center text-muted">Pilih tanggal untuk melihat detail transaksi.</td>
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
