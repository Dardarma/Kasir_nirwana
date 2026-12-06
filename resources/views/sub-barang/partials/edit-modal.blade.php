<div class="modal fade" id="edit" tabindex="-1" role="dialog" aria-labelledby="addModuleLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createModalLabel">Edit Sub Barang</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form method="post" action="" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="form-group">
                    <label for="nama_barang">Nama Barang</label>
                    <select class="form-control select2-remote" name="nama_barang" id="nama_barang" data-type="barang" data-placeholder="-- Pilih Barang --">
                        <option value="">-- Pilih Barang --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="nama">Nama Sub Barang</label>
                    <input type="text" class="form-control" name="sub_nama" id="sub_nama" required>
                </div>
                <div class="form-group">
                    <label for="customer">Customer</label>
                    <select class="form-control select2-remote" name="customer" id="customer" data-type="customer" data-placeholder="-- Pilih Customer --" required>
                        <option value="">-- Pilih Customer --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="nama">Satuan</label>
                    <select class="form-control" name="satuan" id="satuan" required>
                        <option value="">-- Pilih Satuan --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Konversi ke satuan dasar</label>
                    <input type="text" class="form-control" data-konversi readonly>
                </div>
                <div class="form-group">
                    <label for="harga">Harga</label>
                    <input type="number" class="form-control" name="harga" id="harga" required>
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
