<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Requests\ConfirmTransactionDeletion;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Models\Barang;
use App\Models\PrintJob;
use App\Services\NotaPdfService;
use App\Services\ThermalReceiptService;
use App\Services\ReportPdfService;
use App\Models\Transaksi;
use App\Models\Transaksi_detail;
use App\Models\Stok_keluar;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\sub_barang;
use App\Models\Customer;
use App\Models\Satuan;
use Illuminate\Validation\Rule;

class KasirController extends Controller
{
    public function index()
    {

        $customers = Customer::query()
            ->where('status', 'aktif')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return view('kasir.index', compact('customers'));
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'tanggal' => 'required|date',
                'customer_id' => [
                    'required',
                    Rule::exists('customers', 'id')->where(fn ($query) => $query->where('status', 'aktif')
                        ->orWhere('id', $request->attributes->get('revision_customer_id', 0))),
                ],
                'bayar' => 'required|numeric|min:0',
                'customer_bayar' => 'required|numeric|min:0',
                'items' => 'required|array|min:1',
                'metode_pembayaran' => 'required|in:tunai,transfer,qris',
                'items.*.barang_id' => 'required|exists:barang,id',
                'items.*.nama_barang' => 'required|string|max:255',
                'items.*.jumlah' => 'required|numeric|min:0.01|decimal:0,2|max:999999999',
                'items.*.sub_barang_id' => 'required|exists:sub_barang,id',
            ], ['items.*.jumlah.decimal' => 'Jumlah maksimal dua angka desimal. Pilih satuan yang lebih kecil bila diperlukan.', 'items.*.jumlah.min' => 'Jumlah minimal 0,01. Pilih satuan yang lebih kecil bila diperlukan.']);

            $customer = Customer::findOrFail($request->customer_id);

            $customerBayar = $request->customer_bayar;
            $total = 0;

            return DB::transaction(function () use ($request, $customer, $customerBayar, $total) {
                $barangIds = collect($request->items)->pluck('barang_id')->unique();
                $barangTerkunci = Barang::whereIn('id', $barangIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $stokTerpakai = [];
                $conversions = Satuan::konversiStok();

                // Validasi stok sebelum menyimpan
                $items = $request->items;
                foreach ($items as $index => $item) {
                    $original = $request->attributes->get('revision_details', collect())->get($item['detail_id'] ?? null);
                    if ($original && ($original->barang_id != $item['barang_id'] || $original->sub_barang_id != $item['sub_barang_id'])) {
                        $original = null;
                    }
                    $barang = $barangTerkunci->get($item['barang_id']);
                    if (!$barang) {
                        return response()->json([
                            'status' => 'error',
                            'message' => 'Barang dengan ID ' . $item['barang_id'] . ' tidak ditemukan'
                        ], 400);
                    }

                    $subBarang = sub_barang::where('id', $item['sub_barang_id'])
                        ->where('barang_id', $item['barang_id'])
                        ->where('customer_id', $customer->id)
                        ->first();

                    if (! $subBarang || (! $original && ($barang->status !== 'aktif' || $subBarang->status !== 'aktif'))) {
                        throw ValidationException::withMessages([
                            "items.{$index}.sub_barang_id" => 'Sub barang tidak tersedia untuk pelanggan ini.',
                        ]);
                    }

                    if ($barang->isNonStok()) {
                        $priceKey = "items.{$index}.harga";
                        $request->validate(
                            [$priceKey => 'required|integer|min:0|max:2147483647'],
                            [],
                            [$priceKey => "harga satuan {$subBarang->sub_nama}"],
                        );
                        $harga = (int) $request->input($priceKey);
                        $subtotal = (int) round($item['jumlah'] * $harga);
                        $items[$index] = array_replace($item, [
                            'satuan' => $subBarang->satuan,
                            'harga' => $harga,
                            'sub_total' => $subtotal,
                            'jumlah_satuan_terkecil' => 0,
                            'faktor_satuan' => null,
                            'satuan_stok' => null,
                        ]);
                        $total += $subtotal;

                        continue;
                    }

                    $conversion = $conversions[$subBarang->satuan] ?? null;
                    $base = $conversions[$barang->satuan]['dasar'] ?? null;
                    $factor = $conversion && $conversion['dasar'] === $base ? $conversion['faktor'] : 0;
                    $satuanJual = $subBarang->satuan;
                    $hargaJual = $subBarang->harga;
                    if ($original) {
                        $factor = $original->faktor_satuan ?? ($original->jumlah > 0 ? $original->jumlah_satuan_terkecil / $original->jumlah : 0);
                        $base = $original->satuan_stok ?? $base;
                        $satuanJual = $original->satuan;
                        $hargaJual = $original->harga_satuan;
                    }
                    if ($factor <= 0 || $hargaJual === null) {
                        return response()->json([
                            'status' => 'error',
                            'message' => "Konversi satuan untuk barang {$barang->nama_barang} tidak valid."
                        ], 400);
                    }

                    $jumlahSatuanTerkecil = round($item['jumlah'] * $factor, 2);
                    if ($jumlahSatuanTerkecil <= 0 || $jumlahSatuanTerkecil >= 1e14) {
                        return response()->json(['status' => 'error', 'message' => 'Jumlah penjualan tidak valid.'], 422);
                    }
                    $items[$index]['satuan'] = $satuanJual;
                    $items[$index]['faktor_satuan'] = $factor;
                    $items[$index]['satuan_stok'] = $base;
                    $items[$index]['jumlah_satuan_terkecil'] = $jumlahSatuanTerkecil;
                    $items[$index]['harga'] = $hargaJual;
                    $items[$index]['sub_total'] = (int) round($item['jumlah'] * $hargaJual);
                    $total += $items[$index]['sub_total'];

                    // Hitung stok saat ini
                    $stok_masuk = DB::table('stok_masuk')->whereNull('deleted_at')->where('barang_id', $item['barang_id'])->sum('qty_masuk');
                    $stok_keluar = DB::table('stok_keluar')->whereNull('deleted_at')->where('barang_id', $item['barang_id'])->sum('qty_keluar');
                    $stok_tersedia = round($stok_masuk - $stok_keluar - ($stokTerpakai[$barang->id] ?? 0), 2);

                    if ($stok_tersedia < $jumlahSatuanTerkecil) {
                        $stokDalamSatuanJual = format_jumlah($stok_tersedia / $factor);
                        $jumlahDiminta = format_jumlah($item['jumlah']);

                        return response()->json([
                            'status' => 'error',
                            'message' => "Stok tidak mencukupi untuk barang {$barang->nama_barang}. Stok tersedia: {$stokDalamSatuanJual} {$subBarang->satuan}, diminta: {$jumlahDiminta} {$subBarang->satuan}"
                        ], 400);
                    }
                    $stokTerpakai[$barang->id] = ($stokTerpakai[$barang->id] ?? 0) + $jumlahSatuanTerkecil;
                }

                $statusPembayaran = $customerBayar >= $total ? 'lunas' : 'belum_lunas';
                $tanggal_pembayaran = $statusPembayaran === 'lunas' ? Carbon::now()->toDateString() : null;

                $kode_transaksi = Transaksi::generateCode('AS');
                $transaksi = Transaksi::create([
                    'tanggal' => $request->tanggal,
                    'customer_id' => $customer->id,
                    'customer' => $customer->name,
                    'status_pembayaran' => $statusPembayaran,
                    'total_bayar' => $total,
                    'customer_bayar' => $request->customer_bayar,
                    'kode_transaksi' => $kode_transaksi,
                    'jenis_transaksi' => 'penjualan',
                    'tanggal_pembayaran' => $tanggal_pembayaran,
                    'status' => 'aktif',
                    'metode_pembayaran' => $request->metode_pembayaran,
                ]);

                foreach ($items as $item) {
                    $jumlahSatuanTerkecil = $item['jumlah_satuan_terkecil'];
                    $transaksi_detail = Transaksi_detail::create([
                        'transaksi_id' => $transaksi->id,
                        'barang_id' => $item['barang_id'],
                        'jumlah' => $item['jumlah'],
                        'satuan' => $item['satuan'],
                        'nama_barang' => $item['nama_barang'],
                        'harga_satuan' => $item['harga'],
                        'subtotal' => $item['sub_total'],
                        'kategori_barang' => 'jadi',
                        'sub_barang_id' => $item['sub_barang_id'],
                        'jumlah_satuan_terkecil' => $jumlahSatuanTerkecil,
                        'faktor_satuan' => $item['faktor_satuan'],
                        'satuan_stok' => $item['satuan_stok'],
                    ]);

                    if ($jumlahSatuanTerkecil > 0) {
                        Stok_keluar::create([
                            'barang_id' => $item['barang_id'],
                            'transaksi_detail_id' => $transaksi_detail->id,
                            'qty_keluar' => $jumlahSatuanTerkecil,
                        ]);
                    }
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Data kasir berhasil disimpan',
                    'kode_transaksi' => $kode_transaksi,
                    'transaksi_id' => $transaksi->id,
                    'status_pembayaran' => $statusPembayaran,
                    'total_items' => count($request->items)
                ]);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan data kasir'
            ], 400);
        }
    }

    public function downloadNota(Request $request, $id, NotaPdfService $notaPdf, ThermalReceiptService $thermalReceipt, ReportPdfService $reportPdf)
    {
        $transaksi = Transaksi::with(['transaksiDetail', 'customerData'])
            ->where('jenis_transaksi', 'penjualan')
            ->findOrFail($id);

        if ($request->query('format') === 'invoice') {
            $document = $reportPdf->generate([
                'jenis' => 'kasir', 'format' => 'invoice', 'customer_id' => $transaksi->customer_id,
                'transaction_id' => $transaksi->id,
            ]);
            return response()->streamDownload(fn () => print($document['content']), $document['filename'], ['Content-Type' => 'application/pdf']);
        }

        if (config('thermal_print.enabled')) {
            $paperWidth = $request->integer('paper_width') ?: null;
            if ($paperWidth !== null && ! in_array($paperWidth, [58, 80], true)) {
                $paperWidth = null;
            }

            $receipt = $thermalReceipt->build($transaksi, $paperWidth);

            $job = PrintJob::create([
                'transaksi_id' => $transaksi->id,
                'requested_by' => $request->user()?->id,
                'kode_transaksi' => $transaksi->kode_transaksi,
                'paper_width' => $receipt['paper_width'],
                'status' => PrintJob::STATUS_PENDING,
                'payload_base64' => $receipt['payload_base64'],
                'preview_text' => $receipt['preview_text'],
            ]);

            return response()->json([
                'status' => 'queued',
                'message' => 'Struk masuk antrean cetak thermal.',
                'print_job_id' => $job->id,
                'kode_transaksi' => $job->kode_transaksi,
                'paper_width' => $job->paper_width,
                'preview_text' => $job->preview_text,
            ], 201);
        }

        $pdf = $notaPdf->generate($transaksi);
        $filename = 'nota-' . $transaksi->kode_transaksi . '.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function list(Request $request)
    {
        $search = $request->input('table_search', '');
        $paginate = $request->input('paginate', 10);
        $tanggalDari = $request->input('tanggal_dari');
        $tanggalSampai = $request->input('tanggal_sampai');

        $transaksi = Transaksi::with(['transaksiDetail', 'customerData'])
            ->where('jenis_transaksi', 'penjualan')
            ->where('status', 'aktif')
            ->when($search, function ($query, $search) {
                return $query->where(function ($q) use ($search) {
                    $q->where('kode_transaksi', 'like', '%' . $search . '%')
                        ->orWhere('customer', 'like', '%' . $search . '%')
                        ->orWhereHas('customerData', function ($customerQuery) use ($search) {
                            $customerQuery->where('name', 'like', '%' . $search . '%');
                        });
                });
            })
            ->when($tanggalDari && $tanggalSampai, function ($query) use ($tanggalDari, $tanggalSampai) {
                return $query->whereBetween('tanggal', [$tanggalDari, $tanggalSampai]);
            })
            ->orderBy('created_at', 'desc')
            ->paginate($paginate)
            ->withQueryString();

        return view('kasir.history', compact('transaksi'));
    }


    public function getDetail($id)
    {
        $transaksi = Transaksi::with(['transaksiDetail', 'customerData'])
            ->where('jenis_transaksi', 'penjualan')->findOrFail($id);

        try {
            $transaksi->customer = $transaksi->customerData?->name ?? $transaksi->customer;
            return response()->json([
                'status' => 'success',
                'data' => $transaksi->transaksiDetail,
                'transaksi' => $transaksi
            ]);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil detail transaksi'
            ], 500);
        }
    }

    public function getStokRealtime($sub_barang_id)
    {
        try {
            if ($sub_barang_id) {

                $subBarang = sub_barang::with('barang')->select('barang_id', 'satuan')
                    ->where('id', $sub_barang_id)
                    ->firstOrFail();
                if ($subBarang->barang->isNonStok()) {
                    return response()->json([
                        'status' => 'success',
                        'barang_id' => $subBarang->barang_id,
                        'stok' => null,
                        'non_stok' => true,
                        'satuan' => $subBarang->satuan,
                    ]);
                }

                [$base, $factor] = Satuan::dasarStok($subBarang->satuan);
                if ($base !== Satuan::dasarStok($subBarang->barang->satuan)[0] || $factor <= 0) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Konversi satuan barang tidak valid.',
                    ], 422);
                }

                $barang_id = $subBarang->barang_id;
                $stok = get_stok_by_id($barang_id, $factor);

                return response()->json([
                    'status' => 'success',
                    'barang_id' => $barang_id,
                    'stok' => $stok,
                    'satuan' => $subBarang->satuan
                ]);
            } else {
                // Get semua stok
                $stok = get_stok();
                return response()->json([
                    'status' => 'success',
                    'data' => $stok
                ]);
            }
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil data stok'
            ], 500);
        }
    }

    public function getBarangByCustomer($customer_id)
    {
        try {
            $conversions = Satuan::konversiStok();
            $barang = sub_barang::with('barang')
                ->where('customer_id', $customer_id)
                ->whereHas('customer', function ($query) {
                    $query->where('status', 'aktif');
                })
                ->whereHas('barang', function ($query) {
                    $query->where('status', 'aktif');
                })
                ->where('status', 'aktif')
                ->get()
                ->filter(fn ($item) => $item->barang->isNonStok() || (
                    isset($conversions[$item->satuan], $conversions[$item->barang->satuan])
                    && $conversions[$item->satuan]['dasar'] === $conversions[$item->barang->satuan]['dasar']
                ))
                ->values();

            foreach ($barang as $item) {
                $item->non_stok = $item->barang->isNonStok();
                $item->faktor_satuan = $item->non_stok ? null : $conversions[$item->satuan]['faktor'];
            }

            return response()->json([
                'status' => 'success',
                'data' => $barang,
                'message' => 'Data barang berhasil dimuat'
            ]);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil data barang'
            ], 500);
        }
    }

    public function editStatusPembayaran(Request $request, $id)
    {
        $transaksi = Transaksi::where('jenis_transaksi', 'penjualan')->findOrFail($id);

        try {
            return DB::transaction(function () use ($request, $transaksi) {
                $transaksi = Transaksi::lockForUpdate()->findOrFail($transaksi->id);
                if ($transaksi->status !== 'aktif') {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Pembayaran transaksi yang dibatalkan tidak dapat diubah.',
                    ], 422);
                }

                if ($transaksi->status_pembayaran === 'lunas') {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Pembayaran sudah lunas dan tidak dapat diubah.'
                    ], 422);
                }

                $request->validate([
                    'customer_bayar' => 'required|numeric|min:0'
                ]);

                $transaksi->customer_bayar = $request->input('customer_bayar');

                // Update status berdasarkan logic pembayaran
                if ($transaksi->customer_bayar >= $transaksi->total_bayar) {
                    $transaksi->status_pembayaran = 'lunas';
                    $transaksi->tanggal_pembayaran = Carbon::now()->format('Y-m-d');
                } else {
                    $transaksi->status_pembayaran = 'belum_lunas';
                }

                $transaksi->save();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Pembayaran berhasil diupdate',
                    'data' => [
                        'customer_bayar' => $transaksi->customer_bayar,
                        'status_pembayaran' => $transaksi->status_pembayaran,
                        'kembalian' => max(0, $transaksi->customer_bayar - $transaksi->total_bayar)
                    ]
                ]);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengupdate status pembayaran'
            ], 500);
        }
    }

    public function destroy(ConfirmTransactionDeletion $request, $id)
    {
        $transaksi = Transaksi::where('jenis_transaksi', 'penjualan')->findOrFail($id);

        try {

            DB::transaction(function () use ($transaksi) {
                $transaksi = Transaksi::lockForUpdate()->findOrFail($transaksi->id);
                $barangIds = $transaksi->transaksiDetail()->lockForUpdate()->pluck('barang_id');
                Barang::whereIn('id', $barangIds)->orderBy('id')->lockForUpdate()->get();

                Stok_keluar::whereIn('transaksi_detail_id', $transaksi->transaksiDetail()->select('id'))->delete();
                $transaksi->update(['status' => 'dibatalkan']);
            });

            return redirect()->back()->with('success', 'Transaksi ' . $transaksi->kode_transaksi . ' berhasil dihapus dan stok dikembalikan');
        } catch (Exception $e) {
            report($e);
            return redirect()->back()->with('error', 'Gagal menghapus transaksi');
        }
    }
}
