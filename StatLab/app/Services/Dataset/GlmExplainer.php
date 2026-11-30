<?php

namespace App\Services\Dataset;

/**
 * Penjelasan bahasa Indonesia untuk hasil General Linear Model (Univariate, Multivariate, Repeated Measures).
 *
 * Seperti ResultExplainer, semua kalimat dirakit dari ANGKA hasil analisis milik peneliti (F, nilai-p, η² parsial,
 * rata-rata, epsilon, ...) dan cabang kalimat ditentukan oleh data, bukan teks tetap.
 *
 * Bentuk keluaran sama dengan ResultExplainer:
 *   array<int, array{title: string, paragraphs: array<int, string>, items: array<int, string>}>
 */
final class GlmExplainer
{
    // ================================================================== Univariate

    /**
     * @param  array<string, mixed>  $m  info dari GlmAnalyzer::betweenEffects() + levene, cells, observed, conf
     * @return array<int, array<string, mixed>>
     */
    public function univariate(array $m, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $dep = $m['dep'];
        $dfe = $m['dfe'];
        $mr = $m['modelRow'];
        $modelSig = $mr['p'] !== null && $mr['p'] < $alpha;
        $factors = $m['factors'];
        $covs = $m['covs'];
        $typeName = ['Type I', 'Type II', 'Type III'][$m['type'] - 1];

        // 1) Gambaran model
        $design = [];
        if ($factors !== []) {
            $design[] = 'faktor '.implode(', ', $factors);
        }
        if ($covs !== []) {
            $design[] = 'kovariat '.implode(', ', $covs);
        }
        $kind = match (true) {
            $factors === [] => 'regresi dengan kovariat',
            $covs !== [] => 'ANCOVA, yaitu analisis kovarians',
            count($factors) === 1 => 'ANOVA satu arah',
            default => 'ANOVA faktorial '.count($factors).' arah',
        };
        $p = ["{$dep} dianalisis dengan GLM Univariate — {$kind} — pada n = {$m['n']} data dengan ".implode(' dan ', $design).". Jumlah kuadrat yang dipakai: {$typeName}."];
        $p[] = 'Model secara keseluruhan '.($modelSig ? 'signifikan' : 'tidak signifikan')." (F = {$this->n($mr['f'], 3)}, df = {$mr['df']} dan {$dfe}, {$this->pText($mr['p'])}). "
            .($m['r2'] !== null ? "R² = {$this->n($m['r2'], 3)}: sekitar {$this->n($m['r2'] * 100, 1)}% keragaman {$dep} dapat dijelaskan oleh model" : '').'.'
            .($m['adjR2'] !== null ? " Adjusted R² = {$this->n($m['adjR2'], 3)} (R² yang dikoreksi untuk jumlah parameter)." : '');
        if ($m['r2'] !== null && $m['adjR2'] !== null && $m['r2'] - $m['adjR2'] > 0.05) {
            $p[] = 'Selisih R² dan Adjusted R² cukup besar, tanda bahwa jumlah parameter model besar dibanding jumlah data sehingga R² tampak lebih tinggi dari kenyataannya.';
        }
        $p[] = "Root MSE = {$this->n($m['rmse'], 3)}: rata-rata simpangan nilai amatan terhadap nilai prediksi model, dalam satuan {$dep}.";
        $s1 = $this->section('Gambaran model', $p);

        // 2) Hasil tiap efek
        $items = [];
        $sigTerms = [];
        foreach ($m['terms'] as $t) {
            if ($t['f'] === null) {
                continue;
            }
            $sig = $t['p'] < $alpha;
            $kindText = match ($t['kind']) {
                'cov' => 'kovariat',
                default => $t['nFactors'] > 1 ? 'interaksi' : 'efek utama',
            };
            $line = "{$t['label']} ({$kindText}): F({$t['df']}, {$dfe}) = {$this->n($t['f'], 3)}, {$this->pText($t['p'])} — ".($sig ? 'signifikan' : 'tidak signifikan');
            if ($t['eta2'] !== null) {
                $line .= "; η² parsial = {$this->n($t['eta2'], 3)} ({$this->etaLabel($t['eta2'])})";
            }
            if ($sig && $t['eta2'] !== null && $t['eta2'] < 0.01) {
                $line .= ', signifikan namun pengaruhnya sangat kecil (kemungkinan karena data banyak)';
            } elseif (! $sig && $t['eta2'] !== null && $t['eta2'] >= 0.06) {
                $line .= ', pengaruhnya tidak kecil tetapi tidak signifikan (data kemungkinan terlalu sedikit)';
            }
            if ($m['power'] && ! $sig && $t['power'] !== null && $t['power'] < 0.8) {
                $line .= "; observed power hanya {$this->n($t['power'], 2)} sehingga kemampuan mendeteksi efek rendah";
            }
            $items[] = $line.'.';
            if ($sig) {
                $sigTerms[] = $t;
            }
        }
        $p = ['Tiap baris membandingkan variasi yang dijelaskan sebuah efek dengan variasi sisa (Error, MSE = '.$this->n($m['mse'], 3)."). Rasionya F; bila p < α ({$this->alphaText($conf)}) maka H0 \"efek ini tidak berpengaruh\" ditolak."];
        $s2 = $this->section('Hasil tiap efek', $p, $items);

        // 3) Menafsirkan efek yang signifikan
        $p = [];
        $interactions = array_values(array_filter($sigTerms, fn ($t) => $t['kind'] === 'factor' && $t['nFactors'] > 1));
        foreach ($sigTerms as $t) {
            if ($t['kind'] === 'factor' && $t['nFactors'] === 1 && isset($m['observed'][$t['label']])) {
                $obs = $m['observed'][$t['label']];
                usort($obs, fn ($a, $b) => $b['mean'] <=> $a['mean']);
                $hi = $obs[0];
                $lo = $obs[count($obs) - 1];
                $p[] = "Efek utama {$t['label']}: rata-rata {$dep} tertinggi pada kategori {$hi['label']} ({$this->n($hi['mean'])}, n = {$hi['n']}) dan terendah pada {$lo['label']} ({$this->n($lo['mean'])}, n = {$lo['n']}); selisih {$this->n($hi['mean'] - $lo['mean'], 2)}.";
            }
            if ($t['kind'] === 'cov' && isset($m['params'][$t['label']])) {
                $b = $m['params'][$t['label']]['b'];
                $p[] = "Kovariat {$t['label']}: setiap kenaikan 1 satuan {$t['label']}, {$dep} ".($b >= 0 ? 'naik' : 'turun')." rata-rata {$this->n(abs($b), 3)} satuan dengan faktor lain tetap (parameter B = {$this->n($b, 3)}).";
            }
        }
        foreach ($interactions as $t) {
            $p[] = "Interaksi {$t['label']} signifikan: pengaruh satu faktor terhadap {$dep} berbeda menurut kategori faktor lainnya. Karena itu efek utama faktor-faktor yang terlibat sebaiknya tidak ditafsirkan sendiri-sendiri; lihat Estimated Marginal Means per sel atau Pairwise Comparisons.";
        }
        if ($sigTerms === []) {
            $p[] = "Tidak ada efek yang signifikan: perbedaan rata-rata {$dep} antar kategori (dan pengaruh kovariat) tidak lebih besar dari yang bisa muncul akibat variasi acak antar data.";
        }
        $s3 = $this->section($sigTerms === [] ? 'Mengapa tidak ada efek signifikan' : 'Menafsirkan efek yang signifikan', $p);

        // 4) Asumsi
        $p = [];
        if ($m['homogAsked']) {
            $lv = $m['levene'];
            if ($lv === null) {
                $p[] = 'Uji Levene tidak dapat dihitung (sel terlalu sedikit atau tidak ada variasi).';
            } elseif ($lv['p'] < $alpha) {
                $p[] = "Uji Levene signifikan ({$this->pText($lv['p'])}): varians galat tidak sama antar sel, sehingga asumsi homogenitas varians dilanggar. Hasil F lebih dapat dipercaya bila jumlah data tiap sel kurang lebih sama; pertimbangkan transformasi data atau uji yang tahan terhadap varians tidak sama.";
            } else {
                $p[] = "Uji Levene tidak signifikan ({$this->pText($lv['p'])}): varians galat cukup homogen antar sel, asumsi terpenuhi.";
            }
        }
        $c = $m['cells'] ?? null;
        if ($c !== null && $m['factors'] !== []) {
            if ($c['balanced']) {
                $p[] = "Desain seimbang: setiap sel berisi {$c['min']} data, sehingga Type I, II, dan III memberi hasil yang sama untuk efek faktor.";
            } else {
                $p[] = "Desain tidak seimbang: jumlah data per sel berkisar {$c['min']}–{$c['max']}. Karena itu jenis jumlah kuadrat memengaruhi hasil; Type III (bawaan SPSS) menguji tiap efek setelah disesuaikan terhadap efek lain.";
            }
            if ($c['min'] < 5) {
                $p[] = "Ada sel yang hanya berisi {$c['min']} data; rata-rata sel itu kurang stabil dan uji menjadi kurang kuat.";
            }
        }
        $p[] = 'Asumsi lain: galat berdistribusi kira-kira normal dan data antar subjek saling bebas. Pada sampel kecil periksa histogram variabel dependen.';
        $s4 = $this->section('Pemeriksaan asumsi', $p);

        // 5) Perbandingan lanjutan
        $p = [];
        foreach (['posthoc' => 'Post hoc', 'pairwise' => 'Pairwise Comparisons'] as $key => $title) {
            foreach ($m[$key] ?? [] as $factor => $info) {
                $sig = array_values(array_filter($info['pairs'], fn ($x) => $x['p'] < $alpha));
                if ($sig === []) {
                    $p[] = "{$title} ({$info['method']}) untuk {$factor}: tidak ada pasangan kategori yang berbeda signifikan.";

                    continue;
                }
                usort($sig, fn ($a, $b) => abs($b['diff']) <=> abs($a['diff']));
                $lines = array_map(fn ($x) => "{$x['i']} vs {$x['j']} (selisih {$this->n($x['diff'], 2)}, {$this->pText($x['p'])})", array_slice($sig, 0, 4));
                $p[] = "{$title} ({$info['method']}) untuk {$factor}: ".count($sig).' dari '.count($info['pairs']).' pasangan berbeda signifikan, terutama '.implode('; ', $lines).(count($sig) > 4 ? '; …' : '').'.';
            }
        }
        $s5 = $this->section('Perbandingan antar kategori', $p);

        // 6) Intercept
        $i = $m['intercept'];
        $s6 = $this->section('Tentang baris Intercept', $i !== null && $i['f'] !== null ? [
            "Intercept menguji apakah rata-rata {$dep} (rata-rata sel tak berbobot, dengan kovariat bernilai 0) sama dengan nol: F = {$this->n($i['f'], 2)}, {$this->pText($i['p'])}. Uji ini jarang bermakna untuk pertanyaan penelitian; abaikan bila yang dicari adalah perbedaan antar kelompok.",
        ] : []);

        return $this->clean([$s1, $s2, $s3, $s4, $s5, $s6]);
    }

    // ================================================================== Multivariate

    /**
     * @param  array<string, mixed>  $m
     * @return array<int, array<string, mixed>>
     */
    public function multivariate(array $m, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $deps = $m['deps'];
        $p = count($deps);
        $dfe = $m['dfe'];

        // 1) Gambaran
        $design = [];
        if ($m['factors'] !== []) {
            $design[] = 'faktor '.implode(', ', $m['factors']);
        }
        if ($m['covs'] !== []) {
            $design[] = 'kovariat '.implode(', ', $m['covs']);
        }
        $s1 = $this->section('Gambaran analisis', [
            "{$p} variabel dependen (".implode(', ', $deps).") dianalisis serentak dengan GLM Multivariate (MANOVA) pada n = {$m['n']} data, dengan ".implode(' dan ', $design).'. Keunggulan MANOVA: memperhitungkan korelasi antar variabel dependen dan menjaga peluang galat tipe I tetap terkendali dibanding menjalankan ANOVA terpisah.',
            "Uji multivariat membandingkan matriks variasi yang dijelaskan efek (H) dengan matriks variasi sisa (E), df galat = {$dfe}. Ukuran yang dipakai: Pillai's Trace, Wilks' Lambda, Hotelling's Trace, dan Roy's Largest Root.",
        ]);

        // 2) Uji multivariat tiap efek
        $items = [];
        $sigTerms = [];
        foreach ($m['terms'] as $t) {
            if ($t['intercept']) {
                continue;
            }
            $pill = $t['tests'][0];
            $wil = $t['tests'][1];
            $hot = $t['tests'][2];
            $roy = $t['tests'][3];
            $flags = array_map(fn ($s) => $s['p'] !== null && $s['p'] < $alpha, [$pill, $wil, $hot, $roy]);
            $sig = $flags[1];
            $line = "{$t['label']}: Wilks' Λ = {$this->n($wil['value'], 3)}, F({$this->i($wil['df1'])}, {$this->n($wil['df2'], 1)}) = {$this->n($wil['f'], 3)}, {$this->pText($wil['p'])} — ".($sig ? 'signifikan' : 'tidak signifikan')
                ." (η² parsial = {$this->n($wil['eta2'], 3)}, {$this->etaLabel($wil['eta2'])})";
            if (count(array_unique($flags)) > 1) {
                $names = [];
                foreach (["Pillai's Trace", "Wilks' Lambda", "Hotelling's Trace", "Roy's Largest Root"] as $i => $n) {
                    if ($flags[$i]) {
                        $names[] = $n;
                    }
                }
                $line .= '. Keempat statistik tidak sepakat: hanya '.($names === [] ? 'tidak ada' : implode(', ', $names)).' yang signifikan. Pillai\'s Trace paling tahan bila asumsi kesamaan kovarians atau ukuran sel dilanggar, jadi pegang Pillai bila ragu';
            } else {
                $line .= '; keempat statistik sepakat';
            }
            $items[] = $line.'.';
            if ($sig) {
                $sigTerms[] = $t;
            }
        }
        $s2 = $this->section('Uji multivariat tiap efek', [
            "Wilks' Lambda (Λ) adalah proporsi variasi gabungan yang TIDAK dijelaskan efek: semakin mendekati 0 semakin kuat pengaruhnya. H0: vektor rata-rata semua variabel dependen sama di semua kategori. Bila p < α ({$this->alphaText($conf)}) minimal satu variabel dependen berbeda.",
        ], $items);

        // 3) Variabel mana yang berperan
        $p3 = [];
        $items3 = [];
        foreach ($sigTerms as $t) {
            $bits = [];
            foreach ($m['perDv'] as $dv) {
                foreach ($dv['terms'] as $u) {
                    if ($u['label'] === $t['label'] && $u['f'] !== null) {
                        $bits[] = "{$dv['dep']} (F = {$this->n($u['f'], 2)}, {$this->pText($u['p'])}".($u['p'] < $alpha ? ', signifikan' : ', tidak signifikan').')';
                    }
                }
            }
            $items3[] = "{$t['label']}: ".implode('; ', $bits);
        }
        if ($sigTerms !== []) {
            $p3[] = 'Efek multivariat yang signifikan diperiksa lebih lanjut lewat Tests of Between-Subjects Effects (ANOVA terpisah tiap variabel dependen) untuk melihat variabel mana yang menyumbang perbedaan.';
            $p3[] = 'Uji univariat ini tidak dikoreksi untuk banyaknya variabel; agar peluang galat tipe I tetap terkendali, sebagian peneliti memakai α yang dibagi jumlah variabel ('.$this->n($alpha / $p, 4).').';
        } else {
            $p3[] = 'Tidak ada efek multivariat yang signifikan, jadi pemeriksaan univariat per variabel tidak diperlukan; hasilnya hanya sebagai informasi tambahan.';
        }
        $s3 = $this->section('Variabel dependen mana yang berperan', $p3, $items3);

        // 4) Asumsi
        $p4 = [];
        if ($m['homogAsked']) {
            $b = $m['box'];
            if ($b !== null) {
                $p4[] = $b['p'] < $alpha
                    ? "Box's M signifikan ({$this->pText($b['p'])}): matriks kovarians tidak sama antar sel. Box's M sangat sensitif; bila ukuran sel kurang lebih sama MANOVA cukup tahan, bila tidak gunakan Pillai's Trace."
                    : "Box's M tidak signifikan ({$this->pText($b['p'])}): matriks kovarians antar sel cukup sama, asumsi terpenuhi.";
            }
            $bad = [];
            foreach ($m['levene'] as $k => $lv) {
                if ($lv !== null && $lv['p'] < $alpha) {
                    $bad[] = $deps[$k].' ('.$this->pText($lv['p']).')';
                }
            }
            if ($m['levene'] !== []) {
                $p4[] = $bad === []
                    ? 'Uji Levene tidak signifikan pada semua variabel dependen: varians galat homogen.'
                    : 'Uji Levene signifikan pada '.implode(', ', $bad).': varians galat variabel tersebut tidak sama antar sel; tafsirkan ANOVA variabel itu dengan hati-hati.';
            }
            $bt = $m['bartlett'];
            if ($bt !== null) {
                $p4[] = "Bartlett's test of sphericity {$this->pText($bt['p'])}: ".($bt['p'] < $alpha
                    ? 'matriks kovarians galat tidak sebanding dengan matriks identitas, artinya variabel dependen saling berkorelasi (atau bervarians berbeda) sehingga analisis multivariat memang beralasan.'
                    : 'tidak ada bukti variabel dependen berkorelasi; ANOVA terpisah mungkin sudah cukup.');
            }
        }
        $c = $m['cells'];
        if ($m['factors'] !== []) {
            $p4[] = $c['min'] <= $p
                ? "Sel terkecil berisi {$c['min']} data, tidak lebih banyak dari jumlah variabel dependen ({$p}); aturan praktis menganjurkan setiap sel lebih besar dari jumlah variabel."
                : 'Jumlah data tiap sel berkisar '.$c['min'].'–'.$c['max'].($c['balanced'] ? ' (seimbang).' : ' (tidak seimbang).');
        }
        $p4[] = 'Asumsi lain: normalitas multivariat, tidak ada pencilan multivariat, dan hubungan antar variabel dependen kira-kira linear.';
        $s4 = $this->section('Pemeriksaan asumsi', $p4);

        return $this->clean([$s1, $s2, $s3, $s4]);
    }

    // ================================================================== Repeated Measures

    /**
     * @param  array<string, mixed>  $m
     * @return array<int, array<string, mixed>>
     */
    public function repeated(array $m, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $dfe = $m['dfe'];
        $wNames = array_map(fn ($w) => "{$w['name']} ({$w['levels']} level)", $m['wfactors']);

        // 1) Desain
        $p = ['Pengukuran berulang pada subjek yang sama: faktor dalam-subjek '.implode(' dan ', $wNames)." dari {$m['K']} variabel (".implode(', ', $m['varNames']).") pada n = {$m['n']} subjek."];
        if ($m['bFactors'] !== []) {
            $p[] = 'Faktor antar-subjek: '.implode(', ', $m['bFactors']).'. Desain ini disebut mixed (split-plot) ANOVA; interaksi dalam × antar subjek menunjukkan apakah pola perubahan antar kondisi berbeda antar kelompok.';
        }
        if ($m['covs'] !== []) {
            $p[] = 'Kovariat: '.implode(', ', $m['covs']).'.';
        }
        $p[] = 'Karena tiap subjek diukur berkali-kali, variasi antar-subjek dikeluarkan dari galat sehingga uji lebih peka dibanding ANOVA antar kelompok, tetapi mensyaratkan sphericity (varians selisih antar kondisi sama).';
        $s1 = $this->section('Gambaran desain', $p);

        // 2) Sphericity
        $p2 = [];
        $items2 = [];
        $correction = [];
        foreach ($m['effects'] as $e) {
            $sp = $e['sph'];
            if ($e['r'] < 2 || $sp['p'] === null) {
                $correction[$e['label']] = 0;
                $items2[] = "{$e['label']}: hanya 2 level sehingga hanya ada satu selisih; sphericity otomatis terpenuhi dan uji Mauchly tidak diperlukan.";

                continue;
            }
            $viol = $sp['p'] < $alpha;
            $ci = $viol ? ($sp['gg'] < 0.75 ? 1 : 2) : 0;
            $correction[$e['label']] = $ci;
            $items2[] = "{$e['label']}: Mauchly's W = {$this->n($sp['w'], 3)}, χ²({$sp['df']}) = {$this->n($sp['chi'], 2)}, {$this->pText($sp['p'])} — "
                .($viol ? 'sphericity dilanggar' : 'sphericity terpenuhi')
                .". Epsilon Greenhouse-Geisser = {$this->n($sp['gg'], 3)}, Huynh-Feldt = {$this->n($sp['hf'], 3)}, Lower-bound = {$this->n($sp['lb'], 3)}. "
                .($viol
                    ? 'Baca baris '.($ci === 1 ? 'Greenhouse-Geisser (ε < 0.75)' : 'Huynh-Feldt (ε ≥ 0.75)').' pada tabel Within-Subjects Effects, atau gunakan uji multivariat yang tidak mensyaratkan sphericity.'
                    : 'Baris "Sphericity Assumed" boleh dipakai.')
                .($sp['gg'] < 0.75 && ! $viol ? ' (ε cukup kecil; pada sampel kecil uji Mauchly kurang peka, pertimbangkan tetap memakai Greenhouse-Geisser.)' : '');
        }
        $p2[] = 'H0 uji Mauchly: varians selisih antar semua pasangan kondisi sama. Epsilon (ε) berkisar 1/r sampai 1; ε = 1 berarti sphericity sempurna, makin kecil makin parah. Koreksi mengalikan derajat bebas dengan ε sehingga uji lebih konservatif.';
        $s2 = $this->section('Asumsi sphericity', $p2, $items2);

        // 3) Efek dalam-subjek
        $items3 = [];
        $p3 = [];
        foreach ($m['effects'] as $e) {
            $ci = $correction[$e['label']] ?? 0;
            $cname = ['Sphericity Assumed', 'Greenhouse-Geisser', 'Huynh-Feldt'][$ci];
            $eps = [1.0, $e['sph']['gg'], $e['sph']['hf']][$ci];
            foreach ($e['sources'] as $s) {
                if ($s['f'] === null) {
                    continue;
                }
                $pv = $s['p'][$ci];
                $sig = $pv !== null && $pv < $alpha;
                $kind = match ($s['kind']) {
                    'effect' => 'efek utama dalam-subjek',
                    'covariate' => 'interaksi dengan kovariat',
                    default => 'interaksi dengan faktor antar-subjek',
                };
                $df1 = $s['df'] * $eps;
                $df2 = $e['errorDf'] * $eps;
                $items3[] = "{$s['label']} ({$kind}): F({$this->n($df1, 2)}, {$this->n($df2, 2)}) = {$this->n($s['f'], 3)}, {$this->pText($pv)} [{$cname}] — ".($sig ? 'signifikan' : 'tidak signifikan')
                    .($s['eta2'] !== null ? "; η² parsial = {$this->n($s['eta2'], 3)} ({$this->etaLabel($s['eta2'])})" : '').'.';
            }
            // makna efek utama
            $main = $e['sources'][0] ?? null;
            if ($main && $main['f'] !== null) {
                $pv = $main['p'][$ci];
                $p3[] = $pv !== null && $pv < $alpha
                    ? "Efek {$e['label']} signifikan: rata-rata berbeda antar level {$e['label']} dalam subjek yang sama."
                    : "Efek {$e['label']} tidak signifikan: tidak ada bukti rata-rata berubah antar level {$e['label']}.";
                if ($pv !== null && $pv < $alpha) {
                    $ints = array_values(array_filter($e['sources'], fn ($x) => $x['kind'] === 'interaction' && ($x['p'][$ci] ?? 1) < $alpha));
                    if ($ints !== []) {
                        $p3[] = 'Karena interaksi '.implode(', ', array_column($ints, 'label')).' signifikan, pola perubahan berbeda antar kelompok; efek utama sebaiknya ditafsirkan bersama interaksi tersebut (lihat Estimated Marginal Means).';
                    }
                }
            }
        }
        array_unshift($p3, 'Tests of Within-Subjects Effects membandingkan variasi akibat kondisi dengan variasi galat dalam-subjek. Baris yang dipakai di sini mengikuti hasil uji sphericity di atas.');
        $s3 = $this->section('Efek dalam-subjek', $p3, $items3);

        // 4) Multivariat
        $p4 = [];
        foreach ($m['effects'] as $e) {
            if ($e['mv'] === null) {
                continue;
            }
            $w = $e['mv'][1];
            $p4[] = "{$e['label']}: Wilks' Λ = {$this->n($w['value'], 3)}, F({$this->i($w['df1'])}, {$this->i($w['df2'])}) = {$this->n($w['f'], 3)}, {$this->pText($w['p'])} (".($w['p'] < $alpha ? 'signifikan' : 'tidak signifikan').').';
        }
        if ($p4 !== []) {
            array_unshift($p4, 'Uji multivariat memperlakukan tiap kontras sebagai variabel terpisah sehingga TIDAK memerlukan sphericity; berguna sebagai pembanding bila Mauchly signifikan, tetapi kurang bertenaga pada sampel kecil.');
        }
        $s4 = $this->section('Uji multivariat (tanpa asumsi sphericity)', $p4);

        // 5) Kontras
        $p5 = [];
        foreach ($m['effects'] as $e) {
            if ($e['contrasts'] === []) {
                continue;
            }
            $sigC = array_values(array_filter($e['contrasts'], fn ($c) => $c['p'] !== null && $c['p'] < $alpha));
            if ($sigC === []) {
                $p5[] = "{$e['label']}: tidak ada kontras polinomial yang signifikan, jadi tidak ada pola tren yang jelas antar level.";

                continue;
            }
            $texts = array_map(fn ($c) => "{$c['label']} (F = {$this->n($c['f'], 2)}, {$this->pText($c['p'])})", $sigC);
            $first = $sigC[0]['label'];
            $meaning = match (true) {
                str_contains($first, 'Linear') && count($sigC) === 1 => 'pola perubahan berupa kenaikan atau penurunan yang konsisten (garis lurus) antar level',
                str_contains($first, 'Quadratic') => 'ada pola melengkung (naik lalu turun atau sebaliknya) antar level',
                default => 'ada pola tren non-linear antar level',
            };
            $p5[] = "{$e['label']}: kontras signifikan — ".implode('; ', $texts).". Artinya {$meaning}. Arah kenaikan/penurunannya lihat Estimated Marginal Means.";
        }
        $s5 = $this->section('Pola tren (kontras polinomial)', $p5);

        // 6) Antar-subjek
        $p6 = [];
        foreach ($m['between'] as $b) {
            if ($b['label'] === 'Intercept' || $b['f'] === null) {
                continue;
            }
            $p6[] = "{$b['label']}: F({$b['df']}, {$dfe}) = {$this->n($b['f'], 3)}, {$this->pText($b['p'])} (".($b['p'] < $alpha ? 'signifikan' : 'tidak signifikan').') — membandingkan rata-rata semua pengukuran per subjek antar '.($b['kind'] === 'cov' ? 'nilai kovariat' : 'kelompok').'.';
        }
        $s6 = $this->section('Efek antar-subjek', $p6 === [] ? [] : array_merge(['Efek antar-subjek diuji pada variabel transformasi Average (rata-rata semua pengukuran tiap subjek), jadi menjawab apakah tingkat rata-rata keseluruhan berbeda antar kelompok.'], $p6));

        // 7) Perbandingan berpasangan
        $p7 = [];
        foreach ($m['pairwise'] as $factor => $info) {
            $sig = array_values(array_filter($info['pairs'], fn ($x) => $x['p'] < $alpha));
            if ($sig === []) {
                $p7[] = "Pairwise {$factor} ({$info['method']}): tidak ada pasangan level yang berbeda signifikan.";

                continue;
            }
            usort($sig, fn ($a, $b) => abs($b['diff']) <=> abs($a['diff']));
            $lines = array_map(fn ($x) => "{$x['i']} vs {$x['j']} (selisih {$this->n($x['diff'], 2)}, {$this->pText($x['p'])})", array_slice($sig, 0, 4));
            $p7[] = "Pairwise {$factor} ({$info['method']}): ".count($sig).' dari '.count($info['pairs']).' pasangan berbeda signifikan, terutama '.implode('; ', $lines).(count($sig) > 4 ? '; …' : '').'.';
        }
        $s7 = $this->section('Perbandingan berpasangan', $p7);

        // 8) Asumsi lain
        $p8 = [];
        if ($m['homogAsked']) {
            if ($m['box'] !== null) {
                $p8[] = $m['box']['p'] < $alpha
                    ? "Box's M signifikan ({$this->pText($m['box']['p'])}): matriks kovarians antar kelompok berbeda; hasil interaksi dalam × antar-subjek perlu hati-hati, terutama bila ukuran kelompok tidak sama."
                    : "Box's M tidak signifikan ({$this->pText($m['box']['p'])}): matriks kovarians antar kelompok cukup sama.";
            }
            $bad = [];
            foreach ($m['levene'] as $s => $lv) {
                if ($lv !== null && $lv['p'] < $alpha) {
                    $bad[] = $m['varNames'][$s];
                }
            }
            if ($m['levene'] !== []) {
                $p8[] = $bad === [] ? 'Uji Levene tidak signifikan pada semua variabel ukur: varians antar kelompok homogen.' : 'Uji Levene signifikan pada '.implode(', ', $bad).': varians antar kelompok tidak sama pada pengukuran tersebut.';
            }
        }
        $p8[] = 'Asumsi lain: selisih antar kondisi berdistribusi kira-kira normal dan subjek saling bebas.';
        $s8 = $this->section('Asumsi lain', $p8);

        return $this->clean([$s1, $s2, $s3, $s4, $s5, $s6, $s7, $s8]);
    }

    // ================================================================== Bantu

    private function etaLabel(float $eta): string
    {
        return match (true) {
            $eta < 0.01 => 'efek sangat kecil',
            $eta < 0.06 => 'efek kecil',
            $eta < 0.14 => 'efek sedang',
            default => 'efek besar',
        };
    }

    private function pText(?float $p): string
    {
        if ($p === null) {
            return 'p tidak tersedia';
        }

        return $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');
    }

    private function alphaText(int $conf): string
    {
        return rtrim(rtrim(number_format(1 - $conf / 100, 2, '.', ''), '0'), '.');
    }

    /** Bilangan bulat tanpa pembulatan nol di belakang (StatisticsCalculator::format menghapus nol pada angka bulat). */
    private function i(float $v): string
    {
        return number_format($v, 0, '.', '');
    }

    private function n(?float $v, int $d = 2): string
    {
        return StatisticsCalculator::format($v, $d);
    }

    /**
     * @param  array<int, string>  $paragraphs
     * @param  array<int, string>  $items
     */
    private function section(string $title, array $paragraphs, array $items = []): array
    {
        return [
            'title' => $title,
            'paragraphs' => array_values(array_filter($paragraphs, fn ($p) => is_string($p) && $p !== '')),
            'items' => array_values($items),
        ];
    }

    /** @param  array<int, array<string, mixed>>  $sections */
    private function clean(array $sections): array
    {
        return array_values(array_filter($sections, fn ($s) => $s['paragraphs'] !== [] || $s['items'] !== []));
    }
}
