<?php
/**
 * ====================================================================
 *  functions.php - Sistem Reservasi Kamar Hotel (Mini Proyek UAS Struktur Data)
 * ====================================================================
 *  Berkas ini berisi SELURUH implementasi struktur data dan algoritma.
 *  Semuanya ditulis manual (prosedural) tanpa fungsi bawaan PHP seperti
 *  sort(), usort(), asort(), array_push(), array_pop(), array_shift(),
 *  array_unshift(), array_search(), maupun in_array().
 *
 *  Daftar bagian:
 *    A. Konstanta & fungsi bantu (validasi, format)
 *    B. ARRAY 1D  : reservasi aktif, kapasitas tetap 20
 *    C. ARRAY 2D  : denah kamar [lantai 1-4][kamar 1-5]
 *    D. STACK     : riwayat aksi untuk UNDO (LIFO, kapasitas 10)
 *    E. QUEUE     : antrean tamu / waiting list (FIFO, kapasitas 10)
 *    F. SORTING   : Bubble Sort
 *    G. SEARCHING : Linear Search & Binary Search
 *    H. State awal & data contoh
 *    I. Aksi tingkat aplikasi (tambah, ubah, checkout, enqueue, undo, ...)
 *
 *  Seluruh state disimpan dalam satu array $h (di $_SESSION['hotel']):
 *    $h['reservasi']  -> Array 1D (20 slot)         $h['jumlah']     -> jumlah data aktif
 *    $h['denah']      -> Array 2D [1..4][1..5]
 *    $h['stack']      -> ['data' => 10 slot, 'top' => -1]
 *    $h['queue']      -> ['data' => 10 slot, 'front' => 0, 'rear' => -1, 'count' => 0]
 *    $h['no_antrean'] -> penghitung nomor tiket antrean
 */

// ====================================================================
// A. KONSTANTA & FUNGSI BANTU
// ====================================================================
const MAX_RESERVASI    = 20;       // kapasitas tetap Array 1D
const MAX_STACK        = 10;       // kapasitas tetap Stack
const MAX_QUEUE        = 10;       // kapasitas tetap Queue
const JUMLAH_LANTAI    = 4;        // baris Array 2D (indeks 1-4)
const KAMAR_PER_LANTAI = 5;        // kolom Array 2D (indeks 1-5)
const MAX_LAMA_INAP    = 30;       // batas wajar lama inap (malam)
const KAMAR_KOSONG     = 'KOSONG'; // isi sel denah jika kamar belum dipakai

/** Escape output HTML agar aman ditampilkan di browser. */
function e($teks): string
{
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

/** Format angka menjadi Rupiah, contoh: 1200000 -> Rp 1.200.000 */
function rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

/** Membungkus hasil sebuah aksi: ok (true/false) + pesan untuk pengguna. */
function hasil(bool $ok, string $pesan): array
{
    return ['ok' => $ok, 'pesan' => $pesan];
}

/** Mengambil input teks dari $_POST/$_GET dengan aman (bukan array, sudah di-trim). */
function ambilInput(array $sumber, string $kunci): string
{
    if (isset($sumber[$kunci]) && is_scalar($sumber[$kunci])) {
        return trim((string)$sumber[$kunci]);
    }
    return '';
}

/** Nomor kamar yang tampil di denah, contoh lantai 2 kamar 3 -> 203. */
function nomorKamar(int $lantai, int $kamar): int
{
    return $lantai * 100 + $kamar;
}

/** Tarif per malam ditentukan oleh lantai (semakin tinggi semakin mahal). */
function hargaPerMalam(int $lantai): int
{
    if ($lantai === 1) {
        return 350000;
    }
    if ($lantai === 2) {
        return 450000;
    }
    if ($lantai === 3) {
        return 600000;
    }
    return 800000;
}

/** Membuat satu record reservasi (satu elemen Array 1D). */
function buatRecord(string $kode, string $nama, int $lantai, int $kamar, int $lama): array
{
    $harga = hargaPerMalam($lantai);
    return [
        'kode_reservasi'  => $kode,
        'nama_tamu'       => $nama,
        'lantai'          => $lantai,
        'nomor_kamar'     => $kamar,
        'lama_inap'       => $lama,
        'harga_per_malam' => $harga,
        'total_harga'     => $harga * $lama,
    ];
}

/**
 * Validasi bilangan bulat positif dalam rentang [$min, $maks].
 * Mengembalikan '' jika valid (nilai disimpan di $keluaran), atau teks error.
 */
function validasiAngka($mentah, int $min, int $maks, string $label, &$keluaran): string
{
    $teks = trim((string)$mentah);
    if ($teks === '') {
        return $label . ' tidak boleh kosong.';
    }
    if ($teks[0] === '-') {
        return $label . ' tidak boleh bernilai negatif (' . $teks . ').';
    }
    if (!ctype_digit($teks)) {
        return $label . ' harus berupa bilangan bulat positif.';
    }
    $angka = (int)$teks;
    if ($angka < $min || $angka > $maks) {
        return $label . ' harus berada di rentang ' . $min . ' sampai ' . $maks . ' (Anda memasukkan ' . $angka . ').';
    }
    $keluaran = $angka;
    return '';
}

/** Validasi nama tamu: 2-40 karakter, huruf/spasi/titik/apostrof/strip. */
function validasiNama($mentah, &$keluaran): string
{
    $teks = trim(preg_replace('/\s+/', ' ', (string)$mentah));
    if ($teks === '') {
        return 'Nama tamu tidak boleh kosong.';
    }
    if (!preg_match('/^[\p{L}][\p{L} .\'-]{1,39}$/u', $teks)) {
        return 'Nama tamu harus 2 sampai 40 karakter dan hanya berisi huruf, spasi, titik, apostrof, atau tanda hubung.';
    }
    $keluaran = $teks;
    return '';
}

/** Validasi kode reservasi: 3-10 karakter huruf/angka, otomatis jadi huruf besar. */
function validasiKode($mentah, &$keluaran): string
{
    $teks = strtoupper(trim((string)$mentah));
    if ($teks === '') {
        return 'Kode reservasi tidak boleh kosong.';
    }
    if (!preg_match('/^[A-Z0-9]{3,10}$/', $teks)) {
        return 'Kode reservasi harus 3 sampai 10 karakter huruf/angka tanpa spasi (contoh: RSV011).';
    }
    $keluaran = $teks;
    return '';
}

/** Menyimpan pesan sementara (flash) yang tampil sekali di halaman berikutnya. */
function flashTambah(string $tipe, string $teks): void
{
    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['tipe' => $tipe, 'teks' => $teks];
}

/** Mengambil semua pesan flash lalu menghapusnya dari session. */
function flashAmbil(): array
{
    $pesan = isset($_SESSION['flash']) ? $_SESSION['flash'] : [];
    unset($_SESSION['flash']);
    return $pesan;
}

// ====================================================================
// B. ARRAY 1D - DAFTAR RESERVASI AKTIF (kapasitas tetap 20)
// ====================================================================
// Data disimpan RAPAT dari indeks 0 sampai ($h['jumlah'] - 1).
// Slot sisanya berisi null. $h['jumlah'] berfungsi sebagai penunjuk "ukuran logis".
//   Create : isi slot di indeks $h['jumlah'], lalu jumlah++        -> O(1)
//   Read   : loop 0 .. jumlah-1                                    -> O(n)
//   Update : ubah field pada indeks tertentu                       -> O(1)
//   Delete : geser semua elemen di kanan ke kiri, lalu jumlah--    -> O(n)

/** Membuat Array 1D kosong berukuran tetap 20 (semua slot null). */
function arrayReservasiBuat(): array
{
    $data = [];
    for ($i = 0; $i < MAX_RESERVASI; $i++) {
        $data[$i] = null;
    }
    return $data;
}

/** Cek penuh (overflow): true jika 20 slot sudah terpakai. */
function arrayPenuh(array $h): bool
{
    return $h['jumlah'] >= MAX_RESERVASI;
}

/** Cek kosong (underflow): true jika belum ada reservasi aktif. */
function arrayKosong(array $h): bool
{
    return $h['jumlah'] <= 0;
}

/** CREATE: menambah record di akhir data. Mengembalikan false jika penuh. */
function reservasiCreate(array &$h, array $rec): bool
{
    if (arrayPenuh($h)) {
        return false;
    }
    $h['reservasi'][$h['jumlah']] = $rec;
    $h['jumlah']++;
    return true;
}

/** UPDATE: mengubah nama & lama inap pada indeks tertentu, total_harga dihitung ulang. */
function reservasiUpdate(array &$h, int $idx, string $namaBaru, int $lamaBaru): bool
{
    if ($idx < 0 || $idx >= $h['jumlah']) {
        return false;
    }
    $h['reservasi'][$idx]['nama_tamu']   = $namaBaru;
    $h['reservasi'][$idx]['lama_inap']   = $lamaBaru;
    $h['reservasi'][$idx]['total_harga'] = $h['reservasi'][$idx]['harga_per_malam'] * $lamaBaru;
    return true;
}

/** DELETE (checkout): hapus elemen pada $idx dengan menggeser elemen kanan ke kiri. */
function reservasiDelete(array &$h, int $idx): bool
{
    if ($idx < 0 || $idx >= $h['jumlah']) {
        return false;
    }
    for ($i = $idx; $i < $h['jumlah'] - 1; $i++) {
        $h['reservasi'][$i] = $h['reservasi'][$i + 1]; // geser ke kiri
    }
    $h['reservasi'][$h['jumlah'] - 1] = null;          // kosongkan slot terakhir
    $h['jumlah']--;
    return true;
}

/** Menyisipkan record pada indeks tertentu (geser ke kanan). Dipakai oleh UNDO checkout. */
function reservasiInsertAt(array &$h, int $idx, array $rec): bool
{
    if (arrayPenuh($h)) {
        return false;
    }
    if ($idx < 0) {
        $idx = 0;
    }
    if ($idx > $h['jumlah']) {
        $idx = $h['jumlah'];
    }
    for ($i = $h['jumlah']; $i > $idx; $i--) {
        $h['reservasi'][$i] = $h['reservasi'][$i - 1]; // geser ke kanan
    }
    $h['reservasi'][$idx] = $rec;
    $h['jumlah']++;
    return true;
}

/** Mencari indeks reservasi berdasarkan kode (memakai Linear Search). -1 jika tidak ada. */
function cariIndeksKode(array $h, string $kode): int
{
    $banding = 0;
    $indeks = linearSearch($h['reservasi'], $h['jumlah'], 'kode_reservasi', $kode, false, $banding);
    if (isset($indeks[0])) {
        return $indeks[0];
    }
    return -1;
}

/** Membuat kode baru otomatis (RSV001, RSV002, ...) yang belum dipakai. */
function buatKodeBaru(array $h): string
{
    for ($n = 1; $n <= 999; $n++) {
        $kode = 'RSV' . sprintf('%03d', $n);
        if (cariIndeksKode($h, $kode) === -1) {
            return $kode;
        }
    }
    return 'RSV999';
}

// ====================================================================
// C. ARRAY 2D - DENAH KAMAR $denah_kamar[lantai][kamar]
// ====================================================================
// Baris = lantai (1-4), kolom = nomor kamar (1-5). Isi sel:
//   'KOSONG'          -> kamar belum dipakai
//   kode_reservasi    -> kamar ditempati reservasi tersebut (mis. 'RSV003')
// Akses sel: $h['denah'][$lantai][$kamar]  (indeks baris lalu kolom).

/** Membuat matriks 4 x 5 dengan semua sel berisi 'KOSONG' (loop bersarang). */
function denahBuat(): array
{
    $denah = [];
    for ($l = 1; $l <= JUMLAH_LANTAI; $l++) {
        for ($k = 1; $k <= KAMAR_PER_LANTAI; $k++) {
            $denah[$l][$k] = KAMAR_KOSONG;
        }
    }
    return $denah;
}

/** Boundary check: apakah indeks lantai & kamar masih dalam rentang matriks? */
function denahIndeksValid(int $lantai, int $kamar): bool
{
    return $lantai >= 1 && $lantai <= JUMLAH_LANTAI && $kamar >= 1 && $kamar <= KAMAR_PER_LANTAI;
}

/** READ: apakah sel [lantai][kamar] berstatus kosong? */
function denahCekKosong(array $h, int $lantai, int $kamar): bool
{
    if (!denahIndeksValid($lantai, $kamar)) {
        return false;
    }
    return $h['denah'][$lantai][$kamar] === KAMAR_KOSONG;
}

/** WRITE: menulis kode reservasi ke sel. Gagal jika di luar rentang atau sudah terisi. */
function denahIsi(array &$h, int $lantai, int $kamar, string $kode): bool
{
    if (!denahCekKosong($h, $lantai, $kamar)) {
        return false;
    }
    $h['denah'][$lantai][$kamar] = $kode;
    return true;
}

/** WRITE: mengembalikan sel menjadi 'KOSONG' (saat checkout / undo). */
function denahKosongkan(array &$h, int $lantai, int $kamar): bool
{
    if (!denahIndeksValid($lantai, $kamar)) {
        return false;
    }
    $h['denah'][$lantai][$kamar] = KAMAR_KOSONG;
    return true;
}

/** Menghitung jumlah sel yang berstatus kosong (menelusuri seluruh matriks). */
function denahHitungKosong(array $h): int
{
    $jumlah = 0;
    for ($l = 1; $l <= JUMLAH_LANTAI; $l++) {
        for ($k = 1; $k <= KAMAR_PER_LANTAI; $k++) {
            if ($h['denah'][$l][$k] === KAMAR_KOSONG) {
                $jumlah++;
            }
        }
    }
    return $jumlah;
}

/** Mencari kamar kosong pertama (baris demi baris). null jika semua terisi. */
function denahKamarKosongPertama(array $h)
{
    for ($l = 1; $l <= JUMLAH_LANTAI; $l++) {
        for ($k = 1; $k <= KAMAR_PER_LANTAI; $k++) {
            if ($h['denah'][$l][$k] === KAMAR_KOSONG) {
                return ['lantai' => $l, 'kamar' => $k];
            }
        }
    }
    return null;
}

// ====================================================================
// D. STACK (LIFO) - riwayat aksi untuk UNDO
// ====================================================================
// Array tetap berukuran 10 + pointer 'top'.
//   top = -1  -> stack kosong
//   top = 9   -> stack penuh (MAX_STACK - 1)
// Push : top++ lalu isi data[top]      Pop : ambil data[top] lalu top--
// Peek : baca data[top] tanpa mengubah top

/** Membuat stack kosong: 10 slot null dan top = -1. */
function stackBuat(): array
{
    $data = [];
    for ($i = 0; $i < MAX_STACK; $i++) {
        $data[$i] = null;
    }
    return ['data' => $data, 'top' => -1];
}

/** Underflow check: stack kosong bila top = -1. */
function stackIsEmpty(array $s): bool
{
    return $s['top'] === -1;
}

/** Overflow check: stack penuh bila top sudah di indeks terakhir. */
function stackIsFull(array $s): bool
{
    return $s['top'] >= MAX_STACK - 1;
}

/** PUSH: menaruh item di puncak stack. Mengembalikan false jika penuh. */
function stackPush(array &$s, array $item): bool
{
    if (stackIsFull($s)) {
        return false;
    }
    $s['top']++;
    $s['data'][$s['top']] = $item;
    return true;
}

/** POP: mengambil item puncak lalu menurunkan top. Mengembalikan null jika kosong. */
function stackPop(array &$s)
{
    if (stackIsEmpty($s)) {
        return null;
    }
    $item = $s['data'][$s['top']];
    $s['data'][$s['top']] = null;
    $s['top']--;
    return $item;
}

/** PEEK: melihat item puncak tanpa mengeluarkannya. null jika kosong. */
function stackPeek(array $s)
{
    if (stackIsEmpty($s)) {
        return null;
    }
    return $s['data'][$s['top']];
}

/** Deskripsi singkat satu elemen stack untuk ditampilkan di halaman. */
function deskripsiAksi(array $a): string
{
    $kode = $a['data']['kode_reservasi'];
    $nama = $a['data']['nama_tamu'];
    if ($a['jenis'] === 'TAMBAH') {
        return 'TAMBAH ' . $kode . ' (' . $nama . ')';
    }
    if ($a['jenis'] === 'UBAH') {
        return 'UBAH ' . $kode . ' (semula ' . $nama . ', ' . $a['data']['lama_inap'] . ' malam)';
    }
    if ($a['jenis'] === 'CHECKOUT') {
        return 'CHECKOUT ' . $kode . ' (' . $nama . ')';
    }
    return 'ANTREAN ke kamar ' . $kode . ' (' . $nama . ')';
}

// ====================================================================
// E. QUEUE (FIFO) - antrean tamu / waiting list
// ====================================================================
// Circular queue dari array tetap 10 slot dengan pointer:
//   front = indeks elemen terdepan (yang paling dulu masuk)
//   rear  = indeks elemen terakhir (yang paling baru masuk)
//   count = jumlah elemen (untuk membedakan penuh dan kosong)
// Enqueue : rear maju satu langkah (melingkar), isi data[rear]
// Dequeue : ambil data[front], front maju satu langkah (melingkar)

/** Membuat queue kosong: front = 0, rear = -1, count = 0. */
function queueBuat(): array
{
    $data = [];
    for ($i = 0; $i < MAX_QUEUE; $i++) {
        $data[$i] = null;
    }
    return ['data' => $data, 'front' => 0, 'rear' => -1, 'count' => 0];
}

/** Underflow check: queue kosong bila count = 0. */
function queueIsEmpty(array $q): bool
{
    return $q['count'] === 0;
}

/** Overflow check: queue penuh bila count mencapai kapasitas. */
function queueIsFull(array $q): bool
{
    return $q['count'] >= MAX_QUEUE;
}

/** ENQUEUE: menambah item di belakang antrean (rear). false jika penuh. */
function queueEnqueue(array &$q, array $item): bool
{
    if (queueIsFull($q)) {
        return false;
    }
    $q['rear'] = ($q['rear'] + 1) % MAX_QUEUE; // maju satu langkah, melingkar
    $q['data'][$q['rear']] = $item;
    $q['count']++;
    return true;
}

/** DEQUEUE: mengambil item terdepan (front). null jika antrean kosong. */
function queueDequeue(array &$q)
{
    if (queueIsEmpty($q)) {
        return null;
    }
    $item = $q['data'][$q['front']];
    $q['data'][$q['front']] = null;
    $q['front'] = ($q['front'] + 1) % MAX_QUEUE; // maju satu langkah, melingkar
    $q['count']--;
    return $item;
}

/** FRONT/PEEK: melihat item terdepan tanpa mengeluarkannya. null jika kosong. */
function queueFront(array $q)
{
    if (queueIsEmpty($q)) {
        return null;
    }
    return $q['data'][$q['front']];
}

/**
 * Operasi KHUSUS untuk UNDO: mengembalikan tamu ke posisi paling depan
 * (front mundur satu langkah). Bukan operasi FIFO biasa; hanya dipakai
 * agar tamu yang sudah dipindah ke kamar bisa kembali ke antrean semula.
 */
function queueEnqueueFront(array &$q, array $item): bool
{
    if (queueIsFull($q)) {
        return false;
    }
    $q['front'] = ($q['front'] - 1 + MAX_QUEUE) % MAX_QUEUE;
    $q['data'][$q['front']] = $item;
    $q['count']++;
    return true;
}

/** Membuat nomor tiket antrean berikutnya: A001, A002, ... */
function buatTiketAntrean(array &$h): string
{
    $h['no_antrean']++;
    return 'A' . sprintf('%03d', $h['no_antrean']);
}

// ====================================================================
// F. SORTING - BUBBLE SORT (manual)
// ====================================================================

/**
 * Membandingkan dua record berdasarkan atribut.
 * Hasil > 0 jika $a harus berada SETELAH $b, 0 jika sama, < 0 jika sebaliknya.
 */
function bandingkan(array $a, array $b, string $atribut): int
{
    if ($atribut === 'total_harga') {
        if ($a[$atribut] > $b[$atribut]) {
            return 1;
        }
        if ($a[$atribut] < $b[$atribut]) {
            return -1;
        }
        return 0;
    }
    if ($atribut === 'nama_tamu') {
        return strcasecmp($a[$atribut], $b[$atribut]); // A-Z, tidak peka huruf besar/kecil
    }
    return strcmp($a[$atribut], $b[$atribut]);          // kode_reservasi
}

/**
 * BUBBLE SORT (ascending). Bekerja pada SALINAN array, sehingga Array 1D asli
 * tetap berurutan menurut waktu masuk (indeks di Stack tetap valid).
 *   $n        : jumlah elemen yang terisi
 *   $atribut  : 'nama_tamu' (A-Z), 'total_harga' (termurah ke termahal), 'kode_reservasi'
 *   $statistik: diisi jumlah pass, perbandingan, dan penukaran (untuk ditampilkan)
 * Kompleksitas waktu: terburuk/rata-rata O(n^2), terbaik O(n) (karena ada flag $adaTukar).
 * Bersifat stabil: elemen bernilai sama tidak ditukar (hanya tukar jika benar-benar lebih besar).
 */
function bubbleSort(array $data, int $n, string $atribut, array &$statistik): array
{
    $statistik = ['pass' => 0, 'banding' => 0, 'tukar' => 0];
    for ($i = 0; $i < $n - 1; $i++) {
        $adaTukar = false;
        $statistik['pass']++;
        for ($j = 0; $j < $n - 1 - $i; $j++) {
            $statistik['banding']++;
            if (bandingkan($data[$j], $data[$j + 1], $atribut) > 0) {
                $sementara    = $data[$j];       // tukar posisi dua elemen
                $data[$j]     = $data[$j + 1];
                $data[$j + 1] = $sementara;
                $statistik['tukar']++;
                $adaTukar = true;
            }
        }
        if (!$adaTukar) {
            break; // sudah terurut, hentikan lebih awal
        }
    }
    return $data;
}

// ====================================================================
// G. SEARCHING - LINEAR SEARCH & BINARY SEARCH (manual)
// ====================================================================

/**
 * LINEAR SEARCH: memeriksa elemen satu per satu dari indeks 0 sampai $n-1.
 *   $sebagian = true  -> cocok jika nilai MENGANDUNG kata kunci (untuk nama)
 *   $sebagian = false -> cocok jika nilai SAMA PERSIS (untuk kode)
 * Mengembalikan daftar indeks yang cocok (bisa lebih dari satu).
 * Tidak mensyaratkan data terurut. Kompleksitas O(n).
 */
function linearSearch(array $data, int $n, string $atribut, string $kunci, bool $sebagian, int &$perbandingan): array
{
    $hasil = [];
    $perbandingan = 0;
    $kunciKecil = strtolower($kunci);
    if ($kunciKecil === '') {
        return $hasil;
    }
    $jumlah = 0;
    for ($i = 0; $i < $n; $i++) {
        $perbandingan++;
        $nilai = strtolower((string)$data[$i][$atribut]);
        if ($sebagian) {
            $cocok = (strpos($nilai, $kunciKecil) !== false);
        } else {
            $cocok = ($nilai === $kunciKecil);
        }
        if ($cocok) {
            $hasil[$jumlah] = $i;
            $jumlah++;
        }
    }
    return $hasil;
}

/**
 * BINARY SEARCH: syarat WAJIB data sudah terurut menurut $atribut.
 * Setiap langkah membandingkan elemen tengah, lalu membuang separuh data.
 * Mengembalikan indeks (pada array terurut) atau -1. Kompleksitas O(log n).
 */
function binarySearch(array $dataUrut, int $n, string $atribut, string $kunci, int &$perbandingan): int
{
    $perbandingan = 0;
    $bawah = 0;
    $atas  = $n - 1;
    while ($bawah <= $atas) {
        $tengah = intdiv($bawah + $atas, 2);
        $perbandingan++;
        $nilai = (string)$dataUrut[$tengah][$atribut];
        if ($atribut === 'nama_tamu') {
            $banding = strcasecmp($nilai, $kunci);
        } else {
            $banding = strcmp($nilai, strtoupper($kunci));
        }
        if ($banding === 0) {
            return $tengah;
        }
        if ($banding < 0) {
            $bawah = $tengah + 1; // buang separuh kiri
        } else {
            $atas = $tengah - 1;  // buang separuh kanan
        }
    }
    return -1;
}

/**
 * Menjalankan pencarian dari form: memilih algoritma, menyusun hasil + pesan.
 * Binary Search: data disalin, DIURUTKAN dulu dengan Bubble Sort pada atribut
 * yang dicari, baru dicari. Untuk Binary Search nama harus persis (satu hasil).
 */
function jalankanPencarian(array $h, string $kunci, string $by, string $algo): array
{
    $label = ($by === 'nama_tamu') ? 'nama tamu' : 'kode reservasi';
    $out = [
        'kunci' => $kunci, 'by' => $by, 'algo' => $algo, 'label' => $label,
        'tipe' => 'warning', 'pesan' => '', 'hasil' => [], 'jumlah' => 0,
        'banding' => 0, 'statSort' => null,
    ];
    if ($kunci === '') {
        $out['tipe']  = 'error';
        $out['pesan'] = 'Kata kunci pencarian tidak boleh kosong.';
        return $out;
    }
    if (arrayKosong($h)) {
        $out['tipe']  = 'error';
        $out['pesan'] = 'Data reservasi kosong, tidak ada yang bisa dicari.';
        return $out;
    }
    $n = $h['jumlah'];
    $banding = 0;
    if ($algo === 'linear') {
        $indeks = linearSearch($h['reservasi'], $n, $by, $kunci, $by === 'nama_tamu', $banding);
        for ($i = 0; isset($indeks[$i]); $i++) {
            $out['hasil'][$i] = $h['reservasi'][$indeks[$i]];
            $out['jumlah']++;
        }
    } else {
        $stat = [];
        $urut = bubbleSort($h['reservasi'], $n, $by, $stat); // prasyarat: data terurut
        $pos  = binarySearch($urut, $n, $by, $kunci, $banding);
        $out['statSort'] = $stat;
        if ($pos !== -1) {
            $out['hasil'][0] = $urut[$pos];
            $out['jumlah'] = 1;
        }
    }
    $out['banding'] = $banding;
    if ($out['jumlah'] > 0) {
        $out['tipe']  = 'sukses';
        $out['pesan'] = 'Ditemukan ' . $out['jumlah'] . ' data untuk ' . $label . ' "' . $kunci . '".';
    } else {
        $out['tipe']  = 'warning';
        $out['pesan'] = 'Data dengan ' . $label . ' "' . $kunci . '" tidak ditemukan.';
    }
    return $out;
}

// ====================================================================
// H. STATE AWAL & DATA CONTOH
// ====================================================================

/** Membuat state kosong: semua struktur data baru dan belum berisi apa pun. */
function buatStateBaru(): array
{
    return [
        'reservasi'  => arrayReservasiBuat(),
        'jumlah'     => 0,
        'denah'      => denahBuat(),
        'stack'      => stackBuat(),
        'queue'      => queueBuat(),
        'no_antrean' => 0,
    ];
}

/** Mengisi 10 reservasi contoh (Array 1D + Array 2D) dan 4 tamu antrean contoh. */
function isiDataContoh(array &$h): void
{
    $h = buatStateBaru();
    // [kode, nama, lantai, kamar, lama inap]
    $contoh = [
        ['RSV001', 'Budi Santoso',   1, 1, 2],
        ['RSV002', 'Siti Aminah',    1, 3, 3],
        ['RSV003', 'Andi Wijaya',    2, 2, 1],
        ['RSV004', 'Dewi Lestari',   2, 4, 4],
        ['RSV005', 'Rudi Hartono',   3, 1, 2],
        ['RSV006', 'Maya Putri',     3, 5, 5],
        ['RSV007', 'Agus Pratama',   4, 2, 3],
        ['RSV008', 'Nur Hidayah',    4, 3, 2],
        ['RSV009', 'Fajar Ramadhan', 1, 5, 6],
        ['RSV010', 'Lina Marlina',   2, 5, 2],
    ];
    for ($i = 0; $i < 10; $i++) {
        $rec = buatRecord($contoh[$i][0], $contoh[$i][1], $contoh[$i][2], $contoh[$i][3], $contoh[$i][4]);
        reservasiCreate($h, $rec);                                     // isi Array 1D
        denahIsi($h, $rec['lantai'], $rec['nomor_kamar'], $rec['kode_reservasi']); // isi Array 2D
    }
    // Antrean awal (urutan masuk: Hendra paling depan)
    $tamu = [['Hendra Gunawan', 2], ['Rina Susanti', 3], ['Yusuf Maulana', 1], ['Putri Ayu', 4]];
    for ($i = 0; $i < 4; $i++) {
        $tiket = buatTiketAntrean($h);
        queueEnqueue($h['queue'], [
            'tiket'     => $tiket,
            'nama_tamu' => $tamu[$i][0],
            'lama_inap' => $tamu[$i][1],
        ]);
    }
}

// ====================================================================
// I. AKSI TINGKAT APLIKASI
// ====================================================================
// Setiap aksi: validasi -> ubah Array 1D / Array 2D / Queue -> catat ke Stack.
// Aksi hanya dicatat ke Stack jika SELURUH validasi lolos, dan aksi DITOLAK bila
// Stack penuh (agar riwayat Undo selalu konsisten dengan data).
//
// Isi elemen Stack (array asosiatif):
//   'jenis' : TAMBAH | UBAH | CHECKOUT | ANTREAN
//   'data'  : salinan record reservasi (UBAH: kondisi SEBELUM diubah)
//   'indeks': posisi di Array 1D (khusus CHECKOUT, untuk menyisipkan kembali)
//   'tamu'  : item antrean (khusus ANTREAN, untuk dikembalikan ke front)

/** Tambah reservasi baru (Create). */
function aksiTambah(array &$h, array $in): array
{
    if (arrayPenuh($h)) {
        return hasil(false, 'OVERFLOW: Array reservasi penuh (' . MAX_RESERVASI . '/' . MAX_RESERVASI . '). Lakukan Checkout terlebih dahulu.');
    }
    if (stackIsFull($h['stack'])) {
        return hasil(false, 'OVERFLOW: Stack riwayat Undo penuh (' . MAX_STACK . '/' . MAX_STACK . '). Klik Undo atau Bersihkan Riwayat dahulu.');
    }
    $kode = '';
    $nama = '';
    $lantai = 0;
    $kamar = 0;
    $lama = 0;
    $err = validasiKode(ambilInput($in, 'kode'), $kode);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiNama(ambilInput($in, 'nama'), $nama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiAngka(ambilInput($in, 'lantai'), 1, JUMLAH_LANTAI, 'Nomor lantai', $lantai);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiAngka(ambilInput($in, 'kamar'), 1, KAMAR_PER_LANTAI, 'Nomor kamar', $kamar);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiAngka(ambilInput($in, 'lama'), 1, MAX_LAMA_INAP, 'Lama inap', $lama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    if (cariIndeksKode($h, $kode) !== -1) {
        return hasil(false, 'Kode reservasi ' . $kode . ' sudah dipakai (duplikat). Gunakan kode lain.');
    }
    if (!denahCekKosong($h, $lantai, $kamar)) {
        return hasil(false, 'Kamar ' . nomorKamar($lantai, $kamar) . ' (lantai ' . $lantai . ', kamar ' . $kamar . ') sudah terisi oleh ' . $h['denah'][$lantai][$kamar] . '. Pilih kamar yang berstatus KOSONG.');
    }
    $rec = buatRecord($kode, $nama, $lantai, $kamar, $lama);
    reservasiCreate($h, $rec);                 // Array 1D
    denahIsi($h, $lantai, $kamar, $kode);      // Array 2D
    stackPush($h['stack'], ['jenis' => 'TAMBAH', 'data' => $rec]); // catat untuk Undo
    return hasil(true, 'Reservasi ' . $kode . ' atas nama ' . $nama . ' berhasil ditambahkan ke kamar ' . nomorKamar($lantai, $kamar) . '. Total ' . rupiah($rec['total_harga']) . '. Aksi dicatat ke Stack (push).');
}

/** Ubah reservasi (Update): nama tamu & lama inap, total harga dihitung ulang. */
function aksiUbah(array &$h, array $in): array
{
    $kode = strtoupper(ambilInput($in, 'kode'));
    $idx = cariIndeksKode($h, $kode);
    if ($idx === -1) {
        return hasil(false, 'Reservasi dengan kode "' . $kode . '" tidak ditemukan.');
    }
    if (stackIsFull($h['stack'])) {
        return hasil(false, 'OVERFLOW: Stack riwayat Undo penuh (' . MAX_STACK . '/' . MAX_STACK . '). Klik Undo atau Bersihkan Riwayat dahulu.');
    }
    $nama = '';
    $lama = 0;
    $err = validasiNama(ambilInput($in, 'nama'), $nama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiAngka(ambilInput($in, 'lama'), 1, MAX_LAMA_INAP, 'Lama inap', $lama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $sebelum = $h['reservasi'][$idx]; // salinan kondisi lama untuk Undo
    reservasiUpdate($h, $idx, $nama, $lama);
    stackPush($h['stack'], ['jenis' => 'UBAH', 'data' => $sebelum]);
    return hasil(true, 'Reservasi ' . $kode . ' diubah: lama inap ' . $sebelum['lama_inap'] . ' menjadi ' . $lama . ' malam, total harga baru ' . rupiah($h['reservasi'][$idx]['total_harga']) . '. Aksi dicatat ke Stack (push).');
}

/** Checkout (Delete): hapus reservasi dari Array 1D dan kosongkan kamar di Array 2D. */
function aksiCheckout(array &$h, array $in): array
{
    if (arrayKosong($h)) {
        return hasil(false, 'UNDERFLOW: Array reservasi kosong, tidak ada yang bisa di-checkout.');
    }
    $kode = strtoupper(ambilInput($in, 'kode'));
    $idx = cariIndeksKode($h, $kode);
    if ($idx === -1) {
        return hasil(false, 'Reservasi dengan kode "' . $kode . '" tidak ditemukan.');
    }
    if (stackIsFull($h['stack'])) {
        return hasil(false, 'OVERFLOW: Stack riwayat Undo penuh (' . MAX_STACK . '/' . MAX_STACK . '). Klik Undo atau Bersihkan Riwayat dahulu.');
    }
    $rec = $h['reservasi'][$idx];
    reservasiDelete($h, $idx);                                   // Array 1D (geser kiri)
    denahKosongkan($h, $rec['lantai'], $rec['nomor_kamar']);     // Array 2D -> KOSONG
    stackPush($h['stack'], ['jenis' => 'CHECKOUT', 'data' => $rec, 'indeks' => $idx]);
    return hasil(true, 'Checkout ' . $kode . ' (' . $rec['nama_tamu'] . ') berhasil. Kamar ' . nomorKamar($rec['lantai'], $rec['nomor_kamar']) . ' kembali KOSONG. Aksi dicatat ke Stack (push).');
}

/** Enqueue: menambah tamu ke antrean (waiting list). */
function aksiEnqueue(array &$h, array $in): array
{
    if (queueIsFull($h['queue'])) {
        return hasil(false, 'OVERFLOW: Antrean penuh (' . MAX_QUEUE . '/' . MAX_QUEUE . '). Proses (dequeue) tamu terdepan terlebih dahulu.');
    }
    $nama = '';
    $lama = 0;
    $err = validasiNama(ambilInput($in, 'nama'), $nama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $err = validasiAngka(ambilInput($in, 'lama'), 1, MAX_LAMA_INAP, 'Lama inap', $lama);
    if ($err !== '') {
        return hasil(false, $err);
    }
    $tiket = buatTiketAntrean($h);
    queueEnqueue($h['queue'], ['tiket' => $tiket, 'nama_tamu' => $nama, 'lama_inap' => $lama]);
    return hasil(true, 'Tamu ' . $nama . ' masuk antrean dengan tiket ' . $tiket . ' (enqueue di posisi rear).');
}

/** Dequeue: tamu terdepan dipindah ke kamar kosong pertama menjadi reservasi baru. */
function aksiProsesAntrean(array &$h): array
{
    if (queueIsEmpty($h['queue'])) {
        return hasil(false, 'UNDERFLOW: Antrean kosong, tidak ada tamu yang bisa diproses (dequeue ditolak).');
    }
    if (arrayPenuh($h)) {
        return hasil(false, 'OVERFLOW: Array reservasi penuh (' . MAX_RESERVASI . '/' . MAX_RESERVASI . '). Lakukan Checkout agar tamu terdepan bisa diproses.');
    }
    if (stackIsFull($h['stack'])) {
        return hasil(false, 'OVERFLOW: Stack riwayat Undo penuh (' . MAX_STACK . '/' . MAX_STACK . '). Klik Undo atau Bersihkan Riwayat dahulu.');
    }
    $kosong = denahKamarKosongPertama($h);
    if ($kosong === null) {
        return hasil(false, 'Tidak ada kamar berstatus KOSONG. Tamu terdepan tetap menunggu di antrean.');
    }
    $tamu   = queueDequeue($h['queue']); // FIFO: yang pertama masuk, pertama keluar
    $kode   = buatKodeBaru($h);
    $lantai = $kosong['lantai'];
    $kamar  = $kosong['kamar'];
    $rec = buatRecord($kode, $tamu['nama_tamu'], $lantai, $kamar, $tamu['lama_inap']);
    reservasiCreate($h, $rec);
    denahIsi($h, $lantai, $kamar, $kode);
    stackPush($h['stack'], ['jenis' => 'ANTREAN', 'data' => $rec, 'tamu' => $tamu]);
    return hasil(true, 'Dequeue: tamu ' . $tamu['nama_tamu'] . ' (tiket ' . $tamu['tiket'] . ') ditempatkan di kamar ' . nomorKamar($lantai, $kamar) . ' dengan kode ' . $kode . '. Aksi dicatat ke Stack (push).');
}

/** Undo: pop aksi terakhir dari Stack lalu pulihkan Array 1D, Array 2D (dan Queue). */
function aksiUndo(array &$h): array
{
    if (stackIsEmpty($h['stack'])) {
        return hasil(false, 'UNDERFLOW: Stack riwayat kosong, tidak ada aksi yang bisa dibatalkan (pop ditolak).');
    }
    $a = stackPeek($h['stack']); // lihat dulu (peek) agar bisa dicek sebelum di-pop
    $jenis = $a['jenis'];
    $rec = $a['data'];

    // Pra-pemeriksaan: tolak Undo (tanpa pop) bila pemulihan mustahil dilakukan.
    if ($jenis === 'ANTREAN' && queueIsFull($h['queue'])) {
        return hasil(false, 'Undo ditolak: antrean penuh sehingga tamu tidak bisa dikembalikan ke antrean. Proses satu antrean lebih dulu.');
    }
    if ($jenis === 'CHECKOUT') {
        if (arrayPenuh($h)) {
            return hasil(false, 'Undo ditolak: Array reservasi penuh, data checkout tidak bisa dikembalikan.');
        }
        if (!denahCekKosong($h, $rec['lantai'], $rec['nomor_kamar'])) {
            return hasil(false, 'Undo ditolak: kamar ' . nomorKamar($rec['lantai'], $rec['nomor_kamar']) . ' sudah ditempati reservasi lain.');
        }
    }

    stackPop($h['stack']); // POP: aksi terakhir (LIFO) dikeluarkan dari Stack
    $deskripsi = deskripsiAksi($a);

    if ($jenis === 'TAMBAH' || $jenis === 'ANTREAN') {
        // Kebalikan dari tambah: hapus dari Array 1D, kosongkan kamar di Array 2D.
        $idx = cariIndeksKode($h, $rec['kode_reservasi']);
        if ($idx !== -1) {
            reservasiDelete($h, $idx);
            denahKosongkan($h, $rec['lantai'], $rec['nomor_kamar']);
        }
        if ($jenis === 'ANTREAN') {
            queueEnqueueFront($h['queue'], $a['tamu']); // tamu kembali ke posisi terdepan
            return hasil(true, 'UNDO berhasil (pop): ' . $deskripsi . '. Reservasi dihapus, kamar ' . nomorKamar($rec['lantai'], $rec['nomor_kamar']) . ' kembali KOSONG, tamu kembali ke posisi terdepan antrean.');
        }
        return hasil(true, 'UNDO berhasil (pop): ' . $deskripsi . '. Reservasi dihapus dari Array 1D dan kamar ' . nomorKamar($rec['lantai'], $rec['nomor_kamar']) . ' kembali KOSONG.');
    }
    if ($jenis === 'UBAH') {
        // Kebalikan dari ubah: kembalikan record lama (nama, lama inap, total harga).
        $idx = cariIndeksKode($h, $rec['kode_reservasi']);
        if ($idx !== -1) {
            $h['reservasi'][$idx] = $rec;
        }
        return hasil(true, 'UNDO berhasil (pop): ' . $deskripsi . '. Data kembali ke kondisi sebelum diubah, total harga ' . rupiah($rec['total_harga']) . '.');
    }
    // CHECKOUT: sisipkan kembali ke posisi semula di Array 1D dan isi lagi kamarnya.
    reservasiInsertAt($h, $a['indeks'], $rec);
    denahIsi($h, $rec['lantai'], $rec['nomor_kamar'], $rec['kode_reservasi']);
    return hasil(true, 'UNDO berhasil (pop): ' . $deskripsi . '. Reservasi dikembalikan ke Array 1D dan kamar ' . nomorKamar($rec['lantai'], $rec['nomor_kamar']) . ' terisi lagi.');
}

/** Mengosongkan seluruh riwayat Undo dengan pop berulang sampai stack kosong. */
function aksiBersihkanStack(array &$h): array
{
    $dibuang = 0;
    while (!stackIsEmpty($h['stack'])) {
        stackPop($h['stack']);
        $dibuang++;
    }
    if ($dibuang === 0) {
        return hasil(false, 'Stack riwayat sudah kosong, tidak ada yang perlu dibersihkan.');
    }
    return hasil(true, 'Riwayat Undo dibersihkan: ' . $dibuang . ' aksi dibuang (top = -1). Aksi tersebut tidak bisa dibatalkan lagi.');
}
