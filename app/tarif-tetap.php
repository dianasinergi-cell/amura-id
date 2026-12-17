<?php
defined('ABSPATH') || exit;

/** Ongkir sederhana: satu tarif untuk Pulau Jawa dan satu tarif untuk luar Jawa. Pembeli memilih provinsi. */
class AMR_TarifTetap {
    const JAWA = array('Banten', 'DKI Jakarta', 'Jawa Barat', 'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur');
    const LUAR = array('Aceh', 'Sumatera Utara', 'Sumatera Barat', 'Riau', 'Kepulauan Riau', 'Jambi', 'Bengkulu', 'Sumatera Selatan', 'Kepulauan Bangka Belitung', 'Lampung',
        'Bali', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur', 'Kalimantan Barat', 'Kalimantan Tengah', 'Kalimantan Selatan', 'Kalimantan Timur', 'Kalimantan Utara',
        'Sulawesi Utara', 'Gorontalo', 'Sulawesi Tengah', 'Sulawesi Barat', 'Sulawesi Selatan', 'Sulawesi Tenggara', 'Maluku', 'Maluku Utara',
        'Papua', 'Papua Barat', 'Papua Barat Daya', 'Papua Selatan', 'Papua Tengah', 'Papua Pegunungan');

    public function search_districts($q) {
        $q = strtolower(trim($q));
        if (strlen($q) < 3) { return array(); }
        $out = array();
        foreach (array_merge(self::JAWA, self::LUAR) as $p) {
            if (strpos(strtolower($p), $q) !== false) { $out[] = array('code' => sanitize_title($p), 'label' => $p); }
        }
        return $out;
    }
    public function rates($kode, $paket) {
        $cek = function ($l) use ($kode) { return in_array($kode, array_map('sanitize_title', $l), true); };
        $jawa = $cek(self::JAWA);
        if (!$jawa && !$cek(self::LUAR)) { return new WP_Error('wilayah', 'Wilayah tidak dikenal. Pilih ulang provinsi.'); }
        $k = $jawa ? 'jawa' : 'luar';
        $kg = RGC_Settings::get('tetap_per_kg') === 'yes' ? max(1, (int) ceil(((int) $paket['weight_grams'] - 300) / 1000)) : 1;
        return array(array('key' => 'reguler', 'courier' => 'reguler', 'courier_name' => 'Reguler', 'service' => 'REG', 'service_name' => '',
            'cost' => (int) RGC_Settings::get('tetap_' . $k) * $kg, 'etd' => (string) RGC_Settings::get('tetap_etd_' . $k)));
    }
}
