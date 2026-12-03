<?php
// models/protokol_bobot_helper.php

function predikatSiemon(float $total): string
{
    return $total >= 80 ? 'Baik' : ($total >= 60 ? 'Cukup' : 'Kurang');
}

function paginateArr(array $items, int $page, int $perPage = 10): array
{
    $total = count($items);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $cur = min(max(1, $page), $totalPages);
    $off = ($cur - 1) * $perPage;

    return [
        'items'        => array_slice($items, $off, $perPage),
        'total_items'  => $total,
        'total_pages'  => $totalPages,
        'current_page' => $cur,
        'per_page'     => $perPage,
        'from'         => $total === 0 ? 0 : $off + 1,
        'to'           => min($off + $perPage, $total),
    ];
}

function renderPgNav(array $pg, string $param, array $baseQuery): string
{
    if ($pg['total_pages'] <= 1 && $pg['total_items'] === 0) return '';
    $mk = static function (int $p) use ($param, $baseQuery): string {
        return '?' . http_build_query(array_merge($baseQuery, [$param => $p]));
    };
    $start = max(1, $pg['current_page'] - 2);
    $end   = min($pg['total_pages'], $pg['current_page'] + 2);

    $out = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px;">'
         . '<div class="text-muted">Menampilkan ' . (int)$pg['from'] . ' s/d ' . (int)$pg['to'] . ' dari ' . (int)$pg['total_items']
         . ' data (Hal. ' . (int)$pg['current_page'] . '/' . (int)$pg['total_pages'] . ')</div>';
    if ($pg['total_pages'] > 1) {
        $out .= '<ul class="pagination pagination-sm" style="margin:0;">'
              . '<li class="' . ($pg['current_page'] <= 1 ? 'disabled' : '') . '"><a href="' . htmlspecialchars($mk(max(1, $pg['current_page'] - 1))) . '">«</a></li>';
        for ($i = $start; $i <= $end; $i++) {
            $out .= '<li class="' . ($i === $pg['current_page'] ? 'active' : '') . '"><a href="' . htmlspecialchars($mk($i)) . '">' . $i . '</a></li>';
        }
        $out .= '<li class="' . ($pg['current_page'] >= $pg['total_pages'] ? 'disabled' : '') . '"><a href="' . htmlspecialchars($mk(min($pg['total_pages'], $pg['current_page'] + 1))) . '">»</a></li></ul>';
    }
    return $out . '</div>';
}

function getBobotDinamis(PDO $koneksi): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $sql = "SELECT i.id_bobot_item, i.kode_item, i.no_urut, i.kelompok, i.nama_kegiatan,
                   i.field_pemeriksaan, i.urutan_tampil, o.id_bobot_opsi, o.nilai_match,
                   o.label_opsi, o.bobot_nilai, o.urutan_opsi
            FROM protokol_bobot_item i
            LEFT JOIN protokol_bobot_opsi o ON o.id_bobot_item = i.id_bobot_item
            WHERE i.aktif = 1
            ORDER BY i.urutan_tampil ASC, i.id_bobot_item ASC, o.urutan_opsi ASC, o.id_bobot_opsi ASC";
    $items = [];
    foreach ($koneksi->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int)$r['id_bobot_item'];
        $items[$id] ??= [
            'id_bobot_item'     => $id,
            'kode_item'         => $r['kode_item'],
            'no_urut'           => $r['no_urut'],
            'kelompok'          => $r['kelompok'],
            'nama_kegiatan'     => $r['nama_kegiatan'],
            'field_pemeriksaan' => $r['field_pemeriksaan'],
            'max_bobot'         => 0.0,
            'opsi'              => [],
        ];
        if (!empty($r['id_bobot_opsi'])) {
            $bobot = (float)$r['bobot_nilai'];
            if ($bobot > $items[$id]['max_bobot']) $items[$id]['max_bobot'] = $bobot;
            $items[$id]['opsi'][] = [
                'id_bobot_opsi' => (int)$r['id_bobot_opsi'],
                'nilai_match'   => (string)$r['nilai_match'],
                'label_opsi'    => (string)$r['label_opsi'],
                'bobot_nilai'   => $bobot,
            ];
        }
    }
    return $cache = array_values($items);
}

function hitungBobotOtomatisItem(array $item, array $pemeriksaan): array
{
    $field  = $item['field_pemeriksaan'] ?? '';
    $valRaw = ($field !== '' && array_key_exists($field, $pemeriksaan)) ? (string)$pemeriksaan[$field] : '';
    $numVal = is_numeric($valRaw) ? (float)$valRaw : null;

    foreach ($item['opsi'] as $op) {
        $match = trim($op['nilai_match']);
        $ok = ($valRaw !== '' && ($match === $valRaw || strcasecmp($match, $valRaw) === 0));
        if (!$ok && $numVal !== null) {
            if (preg_match('/^(>=|<=|>|<|==|!=)\s*(-?\d+(?:\.\d+)?)$/', $match, $m)) {
                $cmp = (float)$m[2];
                $ok = match ($m[1]) {
                    '>=' => $numVal >= $cmp, '<=' => $numVal <= $cmp,
                    '>'  => $numVal >  $cmp, '<'  => $numVal <  $cmp,
                    '==' => $numVal == $cmp, '!=' => $numVal != $cmp,
                    default => false,
                };
            } elseif (preg_match('/^(-?\d+(?:\.\d+)?)\s*-\s*(-?\d+(?:\.\d+)?)$/', $match, $m)) {
                $ok = ($numVal >= (float)$m[1] && $numVal <= (float)$m[2]);
            }
        }
        if ($ok) {
            return [
                'nilai_field'      => $valRaw,
                'skor_otomatis'    => (float)$op['bobot_nilai'],
                'keterangan_match' => $op['label_opsi'] . ' (' . $op['nilai_match'] . ')',
            ];
        }
    }

    return [
        'nilai_field'      => $valRaw,
        'skor_otomatis'    => 0.0,
        'keterangan_match' => 'Belum ada kecocokan opsi',
    ];
}