<?php
/** Blogium Studio · Performans Merkezi (read-only) */
ini_set('session.gc_maxlifetime', 3600);
session_set_cookie_params(3600);
session_start();
require_once __DIR__.'/includes/security.php';
if (isset($_SESSION['LAST_ACTIVITY']) && time() - (int)$_SESSION['LAST_ACTIVITY'] > 3600) {
    session_unset(); session_destroy(); header('Location: index.php?timeout=1'); exit;
}
if (empty($_SESSION['admin_logged_in'])) { header('Location: index.php'); exit; }
$_SESSION['LAST_ACTIVITY'] = time();
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/performance_data.php';

$selected=(string)($_GET['range'] ?? '30d');
if (!in_array($selected,['24h','7d','30d','3m','6m','1y'],true)) $selected='30d';
$data=pfPerformance($pdo,$selected);
function pe($input): string { return htmlspecialchars((string)$input, ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
function pn($input): string { return $input === null ? '—' : number_format((int)$input,0,',','.'); }
function pp($input): string { return $input === null ? '—' : number_format((float)$input,1,',','.').'%' ; }
function peChange($change): string { if ($change === null) return 'Önceki dönemde veri yok'; return ($change > 0 ? '+' : '').pp($change).' önceki döneme göre'; }
function peStatus($change): string { if ($change === null) return 'neutral'; return $change > 0 ? 'up' : ($change < 0 ? 'down' : 'neutral'); }
function pePath($input): string {
    $str=(string)$input; if ($str==='' || $str==='/') return 'Ana Sayfa';
    if (function_exists('mb_strlen') && function_exists('mb_substr')) return mb_strlen($str,'UTF-8')>80 ? mb_substr($str,0,77,'UTF-8').'…' : $str;
    return strlen($str)>80 ? substr($str,0,77).'…' : $str;
}
function peHostPath($input): ?string {
    $str=(string)$input;
    if (strlen($str)>250 || !str_starts_with($str,'/') || str_starts_with($str,'//') || str_contains($str,'\\') || preg_match('/[\x00-\x1f\x7f]/',$str)) return null;
    return 'https://www.blogium.net'.$str;
}
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="blogium-performans-'.$selected.'-'.date('Ymd').'.csv"');
    header('Cache-Control: no-store, private');
    $out=fopen('php://output','wb'); fwrite($out,"\xef\xbb\xbf");
    fputcsv($out,['Dönem başlangıcı (TR)','Sayfa gösterimi','Yeni hesap','Yorum','Beğeni kaydı (halen mevcut)','Kaydetme kaydı (halen mevcut)','Yeni yazı'],';');
    foreach($data['series'] as $row) fputcsv($out,[$row['key'],$row['visits'],$row['signups'],$row['comments'],$row['likes'],$row['saves'],$row['posts']],';');
    fclose($out); exit;
}
$rangeOptions=['24h'=>'24 saat','7d'=>'1 hafta','30d'=>'30 gün','3m'=>'3 ay','6m'=>'6 ay','1y'=>'1 yıl'];
$lastValue=$data['metrics']['visits']['value'];
$metricCards=[
 ['key'=>'visits','name'=>'Sayfa gösterimi','detail'=>'Çerez izninden bağımsız toplu sayaç','icon'=>'fa-arrow-pointer','tone'=>'violet'],
 ['key'=>'unique','name'=>'Kayıtlı farklı IP','detail'=>'Eski ölçüm; dönemsel izin kapsamı farklı olabilir','icon'=>'fa-users','tone'=>'blue'],
 ['key'=>'signups','name'=>'Oluşturulan hesap','detail'=>'Kayıt tarihi bu dönemde','icon'=>'fa-user-plus','tone'=>'mint'],
 ['key'=>'posts','name'=>'Yayımlanan yazı','detail'=>'Oluşturulma tarihine göre','icon'=>'fa-pen-to-square','tone'=>'amber'],
 ['key'=>'comments','name'=>'Yazılan yorum','detail'=>'Onaylı ve bekleyen birlikte','icon'=>'fa-comments','tone'=>'rose'],
 ['key'=>'likes','name'=>'Beğeni işlemi','detail'=>'Halen mevcut beğeniler','icon'=>'fa-heart','tone'=>'rose'],
 ['key'=>'saves','name'=>'Kaydetme işlemi','detail'=>'Halen mevcut kaydetmeler','icon'=>'fa-bookmark','tone'=>'blue'],
];
?>
<!DOCTYPE html><html lang="tr"><head><?php include __DIR__.'/includes/head.php'; ?>
<link rel="stylesheet" href="assets/css/performance.css?v=<?= (int)@filemtime(__DIR__.'/assets/css/performance.css') ?>">
</head><body>
<?php include __DIR__.'/includes/menu.php'; ?>
<main class="main-content perf-page">
<section class="perf-hero">
 <div class="perf-hero-content">
  <div class="perf-eyebrow"><span class="perf-dot"></span> BLOGIUM STUDIO / ANALİTİK MERKEZİ</div>
  <h1>Performans<span class="perf-hero-star">✳</span></h1>
  <p>İçeriklerinin, ziyaretçilerinin ve topluluğunun gelişimini tek ekranda izle. Gerçek verilerle karşılaştır, eğilimleri keşfet, daha doğru kararlar ver.</p>
  <div class="perf-hero-details"><span><i class="fa-regular fa-clock"></i> Güncellendi: <?= pe($data['generatedAt']) ?></span><span><i class="fa-solid fa-shield-halved"></i> Yalnızca yönetici</span></div>
 </div>
 <div class="perf-hero-graphic" aria-hidden="true"><div class="perf-graphic-line"></div><div class="perf-graphic-circle a"></div><div class="perf-graphic-circle b"></div><div class="perf-graphic-label">DATA <strong>→</strong> INSIGHT</div></div>
</section>
<section class="perf-toolbar" aria-label="Analiz dönemi">
 <div class="perf-toolbar-heading"><span class="perf-toolbar-title"><i class="fa-solid fa-calendar-days"></i> Analiz dönemi</span><span class="perf-range-dates"><?= pe(date('d.m.Y H:i',strtotime($data['start']))) ?> — <?= pe(date('d.m.Y H:i',strtotime($data['end']))) ?> (İstanbul)</span></div>
 <div class="perf-toolbar-actions"><div class="perf-range-list" role="group" aria-label="Dönem seçimi">
  <?php foreach($rangeOptions as $rangeKey=>$label): ?><a class="perf-range <?= $selected===$rangeKey ? 'active':'' ?>" href="performance.php?range=<?= pe($rangeKey) ?>" <?= $selected===$rangeKey ? 'aria-current="page"' : '' ?>><?= pe($label) ?></a><?php endforeach; ?>
  </div><a class="perf-export" href="performance.php?range=<?= pe($selected) ?>&amp;export=csv" title="Tarihsel özetleri CSV olarak indir"><i class="fa-solid fa-file-arrow-down"></i> <span>CSV</span></a></div>
</section>
<?php if ($data['errors']): ?><div class="perf-notice error"><i class="fa-solid fa-triangle-exclamation"></i><div><strong>Bazı veri kaynakları okunamadı.</strong><p>İlgili sorgular sunucu günlüğüne yazıldı. Eksik kaynakların metrikleri hatalı biçimde tahmin edilmez.</p></div></div><?php endif; ?>
<div class="perf-section-head"><div><span class="perf-section-caption">GENEL ÖZET</span><h2>Dönemin nabzı</h2><p>Bir önceki eşit uzunluktaki zaman aralığıyla karşılaştırmalı göstergeler.</p></div><span class="perf-section-suffix"><?= pe($data['rangeLabel']) ?></span></div>
<section class="perf-kpi-grid" aria-label="Temel performans göstergeleri">
<?php foreach($metricCards as $card): $key=$card['key']; $metric=$data['metrics'][$key]; $isFloat=false; $display=$isFloat && $metric['value']!==null ? number_format((float)$metric['value'],2,',','.') : pn($metric['value']); ?>
 <article class="perf-kpi"><div class="perf-kpi-top"><span class="perf-kpi-icon <?= pe($card['tone']) ?>"><i class="fa-solid <?= pe($card['icon']) ?>"></i></span><span class="perf-kpi-change <?= pe(peStatus($metric['change'])) ?>"><i class="fa-solid <?= $metric['change']===null ? 'fa-minus' : ($metric['change']>=0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down') ?>"></i> <?= $metric['change']===null ? '—' : pe(($metric['change']>0?'+':'').pp($metric['change'])) ?></span></div>
 <div class="perf-kpi-label"><?= pe($card['name']) ?></div><div class="perf-kpi-value"><?= pe($display) ?></div>
 <div class="perf-kpi-foot"><span><?= pe($card['detail']) ?></span></div></article>
<?php endforeach; ?>
</section>
<div class="perf-two-grid perf-chart-row">
<section class="perf-panel perf-panel-primary"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">ZAMAN SERİSİ</span><h3>Gelişim grafiği</h3><p>Seçili dönemdeki değişimleri ayrıntılı incele.</p></div><div class="perf-chart-choices"><label for="perfMeasure" class="sr-only">Gösterge</label><select id="perfMeasure"><option value="visits">Sayfa gösterimi</option><option value="signups">Yeni hesap</option><option value="posts">Yazı</option><option value="comments">Yorum</option><option value="likes">Beğeni</option><option value="saves">Kaydetme</option></select><button type="button" id="perfLine" class="perf-chart-type selected" aria-label="Çizgi grafiği" aria-pressed="true"><i class="fa-solid fa-chart-line"></i></button><button type="button" id="perfBars" class="perf-chart-type" aria-label="Sütun grafiği" aria-pressed="false"><i class="fa-solid fa-chart-column"></i></button></div></div>
<div class="perf-chart-stage"><div class="perf-chart-ylabel" id="perfChartLabel">Sayfa gösterimleri</div><div id="perfTrend" class="perf-trend" role="img" aria-label="Dönem bazlı eğilim grafiği"><div class="perf-chart-loading">Grafik hazırlanıyor...</div></div></div>
<div class="perf-chart-foot"><div><span class="perf-foot-dot purple"></span><span id="perfLegendLabel">Sayfa gösterimi</span></div><span>Veriler İstanbul saatine göre gruplanır.</span></div></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">YÜZDESEL PAYLAR</span><h3>Trafik dağılımı</h3><p>Hangi sayfa türleri daha sık ziyaret ediliyor?</p></div></div>
<div class="perf-donut-layout"><div class="perf-donut" id="perfDonut" role="img" aria-label="Sayfa türlerine göre ziyaret dağılımı"><span class="perf-donut-hole"><small>TOPLAM</small><strong><?= pn($data['metrics']['visits']['value']) ?></strong><small>gösterim</small></span></div><div class="perf-donut-legend" id="perfDonutLegend"><span class="perf-empty">Dağılım hazırlanıyor...</span></div></div></section>
</div>
<div class="perf-two-grid perf-mid-row">
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">GÖSTERİM SAATLERİ</span><h3>Saatlik yoğunluk</h3><p>Günün hangi saatleri daha hareketli?</p></div><span class="perf-period-pill">00:00–23:59</span></div><div class="perf-hour-chart" id="perfHourly" role="img" aria-label="Saat başına sayfa gösterimi yoğunluğu"></div><div class="perf-peak-list" id="perfPeakHours"></div></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">ETKİLEŞİM ANALİZİ</span><h3>Topluluk hareketleri</h3><p>Dönemin kullanıcı eylemleri ve oranları.</p></div></div><div class="perf-engagement" id="perfEngagement"></div>
<div class="perf-engagement-summary"><div><span>Onaylanan yorum</span><strong><?= pn($data['commentsByStatus']['approved']) ?></strong></div><div><span>Bekleyen yorum</span><strong><?= pn($data['commentsByStatus']['pending']) ?></strong></div><div><span>Toplam yeni hesap</span><strong><?= pn($data['metrics']['signups']['value']) ?></strong></div></div></section>
</div>
<section class="perf-panel perf-heat-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">HAFTANIN RİTMİ</span><h3>Haftalık aktivite ısı haritası</h3><p>Seçili dönemde haftanın günlerine ve saatlere göre toplam sayfa gösterimleri (saatler: Türkiye).</p></div><div class="perf-heat-scale"><span>Az</span><i></i><i></i><i></i><i></i><span>Çok</span></div></div><div class="perf-heat-scroll"><div class="perf-heatmap" id="perfHeatmap" role="img" aria-label="7 gün ve 24 saatlik yoğunluk matrisi"></div></div><div class="perf-heat-foot"><i class="fa-solid fa-circle-info"></i> Isı haritası, seçili dönemdeki aynı haftalık gün ve saatlerin toplamını gösterir.</div></section>
<div class="perf-section-head"><div><span class="perf-section-caption">DİJİTAL BÜYÜME</span><h2>Kitle &amp; içerik</h2><p>Kayıt akışı, sayfa görüntülemeleri ve içerik büyüklüğü.</p></div></div>
<div class="perf-three-grid">
<section class="perf-panel perf-funnel-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">KAYIT AKIŞI</span><h3>Hesap oluşturma</h3><p>Giriş / kayıt sayfası toplam gösterimleri ve yeni hesaplar; kişi bazlı huni değil.</p></div></div><div class="perf-funnel-step"><div><span>Giriş sayfası gösterimi</span><strong><?= pn($data['signinPageVisits']) ?></strong></div><div class="perf-funnel-track"><span style="width:100%"></span></div></div><div class="perf-funnel-step"><div><span>Kayıt sayfası gösterimi</span><strong><?= pn($data['signupPageVisits']) ?></strong></div><div class="perf-funnel-track"><span style="width:<?= $data['signinPageVisits']>0 && $data['signupPageVisits']!==null ? min(100,round(((int)$data['signupPageVisits']/(int)$data['signinPageVisits'])*100)) : 0 ?>%"></span></div></div><div class="perf-funnel-step"><div><span>Oluşturulan hesap</span><strong><?= pn($data['metrics']['signups']['value']) ?></strong></div><div class="perf-funnel-track"><span style="width:<?= $data['signupPageVisits']>0 && $data['metrics']['signups']['value']!==null ? min(100,round(((int)$data['metrics']['signups']['value']/(int)$data['signupPageVisits'])*100)) : 0 ?>%"></span></div></div><div class="perf-panel-warning"><i class="fa-solid fa-circle-info"></i> Bunlar farklı olayların sayılarıdır, kullanıcı bazlı dönüşüm hunisi değildir. Kayıt oranı veya başarı oranı olarak yorumlanmamalıdır.</div></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">BÜYÜME GÖSTERGELERİ</span><h3>Topluluk özeti</h3><p>Yeni ve toplam hesap görünümü.</p></div></div><div class="perf-total-big"><small>TOPLAM KAYITLI HESAP</small><strong><?= pn($data['totalUsers']) ?></strong><span><i class="fa-solid fa-user-group"></i> Platformdaki bütün hesaplar</span></div><div class="perf-compare-rows"><div><span>Bu dönemde katılanlar</span><strong><?= pn($data['metrics']['signups']['value']) ?></strong></div><div><span>Önceki dönemde</span><strong><?= pn($data['metrics']['signups']['previous']) ?></strong></div><div><span>Değişim</span><strong class="perf-text-<?= pe(peStatus($data['metrics']['signups']['change'])) ?>"><?= pe(($data['metrics']['signups']['change']>0?'+':'').pp($data['metrics']['signups']['change'])) ?></strong></div></div></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">TÜM ZAMANLAR</span><h3>İçerik envanteri</h3><p>Yayımlanan tüm yazıların birikimli sayaçları.</p></div></div><div class="perf-inventory"><div><span><i class="fa-solid fa-newspaper"></i> Toplam yazı</span><strong><?= pn($data['totals']['posts']??null) ?></strong></div><div><span><i class="fa-regular fa-eye"></i> Yazı görüntülenmesi</span><strong><?= pn($data['totals']['reads']??null) ?></strong></div><div><span><i class="fa-regular fa-heart"></i> Beğeni sayacı</span><strong><?= pn($data['totals']['likes']??null) ?></strong></div><div><span><i class="fa-regular fa-bookmark"></i> Kaydetme sayacı</span><strong><?= pn($data['totals']['saves']??null) ?></strong></div></div><div class="perf-mini-callout">Bu kutudaki sayaçlar <strong>tüm zamanları</strong> kapsar; tarih filtresine bağlı değildir.</div></section>
</div>
<div class="perf-section-head"><div><span class="perf-section-caption">İÇERİK PERFORMANSI</span><h2>En çok ilgi görenler</h2><p>Ziyaret edilen sayfalar, yazı başarıları ve kategorilerin dağılımı.</p></div></div>
<div class="perf-two-grid perf-rank-row">
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">SEÇİLİ DÖNEM</span><h3>En çok görüntülenen sayfalar</h3><p>Kamuya açık sayfa yolları; arama sorguları ve kimlik verileri tutulmaz.</p></div><span class="perf-period-pill">TOP 20</span></div><div class="perf-ranking">
<?php $pageMax = max(1, (int)($data['topPages'][0]['total']??0)); foreach($data['topPages'] as $i=>$page): $link=peHostPath($page['path']); ?>
<div class="perf-rank"><span class="perf-rank-number"><?= sprintf('%02d',$i+1) ?></span><div class="perf-rank-body"><div class="perf-rank-title"><?php if($link): ?><a href="<?= pe($link) ?>" target="_blank" rel="noopener noreferrer" title="<?= pe($page['path']) ?>"><?= pe(pePath($page['path'])) ?></a><?php else: ?><?= pe(pePath($page['path'])) ?><?php endif; ?></div><div class="perf-rank-bar"><span style="width:<?= min(100,round((int)$page['total']/$pageMax*100)) ?>%"></span></div></div><span class="perf-rank-stats"><strong class="perf-rank-count"><?= pn($page['total']) ?></strong><small><?= $lastValue>0 ? pp((int)$page['total']/$lastValue*100) : '—' ?> pay</small></span></div>
<?php endforeach; if (!$data['topPages']): ?><p class="perf-empty">Bu döneme ait sayfa gösterimi bulunamadı.</p><?php endif; ?></div></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">TÜM ZAMANLAR</span><h3>En çok okunan yazılar</h3><p>Yazı görüntülenme sayacına göre sıralama.</p></div><span class="perf-period-pill">TOP 12</span></div><div class="perf-ranking">
<?php $postMax = max(1,(int)($data['topPosts'][0]['views']??0)); foreach($data['topPosts'] as $i=>$post): ?>
<div class="perf-rank"><span class="perf-rank-number"><?= sprintf('%02d',$i+1) ?></span><div class="perf-rank-body"><div class="perf-rank-title"><a href="/yazi/<?= rawurlencode((string)$post['slug']) ?>" target="_blank" rel="noopener noreferrer" title="<?= pe($post['title']) ?>"><?= pe($post['title']) ?></a></div><div class="perf-rank-sub"><?= pe($post['category']??'Kategorisiz') ?> · <?= pn($post['like_count']) ?> beğeni</div><div class="perf-rank-bar"><span style="width:<?= min(100,round((int)$post['views']/$postMax*100)) ?>%"></span></div></div><strong class="perf-rank-count"><?= pn($post['views']) ?></strong></div>
<?php endforeach; if (!$data['topPosts']): ?><p class="perf-empty">Yazı kaydı yok.</p><?php endif; ?></div></section>
</div>
<div class="perf-two-grid perf-bottom-grid"><section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">KATEGORİ ANALİZİ · TÜM ZAMANLAR</span><h3>Kategori performansı</h3><p>Biriken yazı görüntülenmeleri ve içerik sayıları.</p></div></div><div class="perf-category-list">
<?php $catTotal=array_sum(array_map(static fn($r)=>(int)$r['views'],$data['categories'])); foreach($data['categories'] as $cat): $share=$catTotal>0 ? (float)$cat['views']/$catTotal*100:0; ?>
<div class="perf-category"><div class="perf-cat-main"><span><?= pe($cat['name']) ?></span><strong><?= pn($cat['views']) ?> <small>(<?= pp($share) ?>)</small></strong></div><div class="perf-cat-bar"><span style="width:<?= round($share,2) ?>%"></span></div><span class="perf-cat-foot"><?= pn($cat['post_count']) ?> yazı · <?= pn($cat['likes']) ?> beğeni · <?= pn($cat['saves']) ?> kaydetme</span></div>
<?php endforeach; if (!$data['categories']): ?><p class="perf-empty">Kategori verisi bulunamadı.</p><?php endif; ?></div><p class="perf-data-note">Yüzdeler, listelenen en fazla 12 kategorinin görüntülenme toplamına göredir.</p></section>
<section class="perf-panel"><div class="perf-panel-header"><div><span class="perf-panel-eyebrow">DÖNEM KARŞILAŞTIRMASI</span><h3>Detaylı büyüme tablosu</h3><p>Seçili dönem ve bir önceki eş süreli dönem.</p></div></div><div class="perf-table-scroll"><table class="perf-diff-table"><thead><tr><th>Gösterge</th><th>Şimdi</th><th>Önce</th><th>Değişim</th></tr></thead><tbody>
<?php foreach($metricCards as $card): $metric=$data['metrics'][$card['key']];$isFloat=false; ?><tr><td><?= pe($card['name']) ?></td><td><?= $isFloat && $metric['value']!==null ? pe(number_format($metric['value'],2,',','.')) : pn($metric['value']) ?></td><td><?= $isFloat && $metric['previous']!==null ? pe(number_format($metric['previous'],2,',','.')) : pn($metric['previous']) ?></td><td class="perf-text-<?= pe(peStatus($metric['change'])) ?>"><?= pe(($metric['change']>0?'+':'').pp($metric['change'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div><div class="perf-compare-note">Dönem karşılaştırmasında sıfırdan başlayan artışlar için yüzde verilmez; bu durum “—” ile belirtilir.</div></section></div>
<div class="perf-method"><div class="perf-method-icon"><i class="fa-solid fa-circle-info"></i></div><div><strong>Veri kapsamı ve ölçüm yöntemi</strong><p>Sayfa gösterimleri, <code>blogium_pageviews_hourly</code> tablosundaki çerez izninden bağımsız, saat ve kamuya açık sayfa bazında toplu istek sayılarıdır. Yeni sayaç IP adresi, oturum kimliği, çerez değeri, arama terimi veya kişi bazlı gezinme geçmişi saklamaz. Her GET ayrı görüntüleme sayılabilir; bot filtresi kusursuz değildir. <strong>Bu sayı tekil kişi ya da oturum sayısı değildir.</strong> "Kayıtlı farklı IP" ayrı <code>visitor_analytics</code> tablosundaki eski ve yeni kayıtların sayımıdır; çerez sistemi öncesi kayıtlar bulunabilir, bugün ise yalnızca izinli kayıt oluşturulur. Bu veri kesin kişi sayısı değildir. Yeni toplu sayaç kurulduğu tarihten önceki gösterimler sonradan oluşturulmaz. Gerçek oturum açma, cihaz, ülke, referrer ve hemen çıkma verileri bu ölçümde bulunmaz; bunlar tahmin edilmez. Beğeni/kaydetme tabloları güncel durum kayıtları olduğu için sonradan kaldırılan işlemler geriye dönük gösterilemez. <strong>Google Analytics 4 verileri bu ekrana doğrudan aktarılmıyor.</strong></p></div></div>
<footer class="perf-footer">BLOGIUM STUDIO <span>✦</span> PERFORMANS MERKEZİ · İstanbul saati (UTC+03:00)</footer>
</main>
<script id="perfData" type="application/json"><?= json_encode(['series'=>$data['series'],'pageTypes'=>$data['pageTypes'],'hourly'=>$data['hourly'],'heatmap'=>$data['heatmap'],'peakHours'=>$data['peakHours'],'metrics'=>$data['metrics']],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script defer src="assets/js/performance.js?v=<?= (int)@filemtime(__DIR__.'/assets/js/performance.js') ?>"></script>
</body></html>
