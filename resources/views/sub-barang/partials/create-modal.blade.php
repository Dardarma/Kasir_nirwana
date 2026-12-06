<div class="modal fade" id="add" tabindex="-1" role="dialog" aria-labelledby="addModuleLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createModalLabel">Add Sub Barang</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form method="post" action="{{ route('sub_barang.store', [], false) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="form-group">
                        <label for="nama_barang">Nama Barang</label>
                        <select class="form-control select2-remote" name="barang" id="add_nama_barang" data-type="barang" data-placeholder="-- Pilih Barang --">
                            <option value="">-- Pilih Barang --</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="nama">Nama Sub Barang</label>
                        <input type="text" class="form-control" name="sub_nama" id="add_sub_nama" required>
                    </div>
                    <div class="form-group">
                        <label for="add_customer">Customer</label>
                        <select class="form-control select2-remote" name="customer" id="add_customer" data-type="customer" data-placeholder="-- Pilih Customer --" required>
                            <option value="">-- Pilih Customer --</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="nama">Satuan</label>
                        <select class="form-control" name="satuan" id="add_satuan_select" required>
                            <option value="">-- Pilih Satuan --</option>
                        </select>
                    </div>
                     <div class="form-group">
                        <label>Konversi ke satuan dasar</label>
                        <input type="text" class="form-control" data-konversi readonly>
                    </div>
                    <div class="form-group">
                        <label for="add_harga">Harga</label>
                        <input type="number" class="form-control" name="harga" id="add_harga" required>
                    </div>
                    <div class="my-2">
                        <button type="submit" class="btn btn-primary">Simpan</button>
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
