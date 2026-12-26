<?php
/**
 * Blogium Performans - read-only aggregate analytics.
 * All time ranges are Europe/Istanbul, timestamps in the existing PDO +03 connection.
 * Source: blogium_pageviews_hourly (anonymous pageview aggregates, excluding auth bot noise)
 * plus visitor_analytics (consented distinct IP only), blog_users, posts, comments,
 * user_likes, saved_posts.
 */

declare(strict_types=1);

function pfQuery(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function pfScalar(PDO $pdo, string $sql, array $params = []): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}
function pfTime(DateTimeImmutable $value): string { return $value->format('Y-m-d H:i:s'); }
function pfMetric(PDO $pdo, string $table, string $column, DateTimeImmutable $start, DateTimeImmutable $end, array &$errors, string $where = ''): ?int {
    $allowed = [
        'visitor_analytics'=>['visit_date'], 'blog_users'=>['created_at'],
        'posts'=>['created_at'], 'comments'=>['created_at'],
        'user_likes'=>['created_at'], 'saved_posts'=>['created_at']
    ];
    if (!in_array($column, $allowed[$table] ?? [], true)) return null;
    try {
        return pfScalar($pdo, "SELECT COUNT(*) FROM `$table` WHERE `$column` >= ? AND `$column` < ?" . $where, [pfTime($start), pfTime($end)]);
    } catch (Throwable $e) {
        error_log('Blogium performance metric '.$table.': '.$e->getMessage());
        $errors[$table] = 'Bu veri kaynağı şu anda okunamıyor.';
        return null;
    }
}
function pfAggregateMetric(PDO $pdo, DateTimeImmutable $start, DateTimeImmutable $end, array &$errors): ?int {
    try {
        // Eski /signin ve /signup bot kayıtlarını (page_type = 'auth') ana görüntüleme sayısından hariç tut.
        return pfScalar(
            $pdo,
            "SELECT COALESCE(SUM(views), 0) FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth'",
            [pfTime($start), pfTime($end)]
        );
    } catch (Throwable $e) {
        error_log('Blogium aggregate views: '.$e->getMessage());
        $errors['aggregate_pageviews'] = 'Toplu sayfa gösterimi tablosuna erişilemiyor. Önce SQL kurulumu yapılmalı.';
        return null;
    }
}
function pfSafeQuery(PDO $pdo, string $key, string $sql, array $params, array &$errors): array {
    try { return pfQuery($pdo, $sql, $params); }
    catch (Throwable $e) { error_log('Blogium performance '.$key.': '.$e->getMessage()); $errors[$key] = 'Veri kaynağı okunamadı.'; return []; }
}
function pfPercent(?int $value, ?int $previous): ?float {
    if ($value === null || $previous === null || $previous === 0) return null;
    return round(($value - $previous) * 100 / $previous, 1);
}
function pfLabel(DateTimeImmutable $date, string $unit): string {
    if ($unit === 'hour') return $date->format('H:i');
    if ($unit === 'month') return ['','Oca','Şub','Mar','Nis','May','Haz','Tem','Ağu','Eyl','Eki','Kas','Ara'][(int)$date->format('n')].' '.$date->format('Y');
    return $date->format('d.m');
}
function pfBuckets(DateTimeImmutable $from, DateTimeImmutable $to, string $unit): array {
    if ($unit === 'hour') $cursor = $from->setTime((int)$from->format('H'),0);
    elseif ($unit === 'month') $cursor = $from->modify('first day of this month')->setTime(0,0);
    elseif ($unit === 'week') $cursor = $from->modify('monday this week')->setTime(0,0);
    else $cursor = $from->setTime(0,0);
    $interval = ['hour'=>'+1 hour','day'=>'+1 day','week'=>'+1 week','month'=>'+1 month'][$unit];
    $list = [];
    for ($i=0; $cursor < $to && $i < 400; $i++) {
        $key = $cursor->format('Y-m-d H:i:s');
        $list[$key] = ['key'=>$key,'label'=>pfLabel($cursor,$unit), 'date'=>$cursor->format('Y-m-d'), 'visits'=>0,'signups'=>0,'comments'=>0,'likes'=>0,'saves'=>0,'posts'=>0];
        $cursor = $cursor->modify($interval);
    }
    return $list;
}
function pfGrouping(string $column, string $unit): string {
    if ($unit === 'hour') return "DATE_FORMAT($column, '%Y-%m-%d %H:00:00')";
    if ($unit === 'month') return "DATE_FORMAT($column, '%Y-%m-01 00:00:00')";
    if ($unit === 'week') return "DATE_FORMAT(DATE_SUB(DATE($column), INTERVAL WEEKDAY($column) DAY), '%Y-%m-%d 00:00:00')";
    return "DATE_FORMAT($column, '%Y-%m-%d 00:00:00')";
}
function pfSeries(PDO $pdo, DateTimeImmutable $from, DateTimeImmutable $to, string $unit, array &$errors): array {
    $buckets = pfBuckets($from, $to, $unit);
    $viewGroup = pfGrouping('hour_start', $unit);
    $viewRows = pfSafeQuery(
        $pdo,
        'series_pageviews',
        "SELECT $viewGroup AS bucket, SUM(views) AS value FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth' GROUP BY bucket ORDER BY bucket",
        [pfTime($from), pfTime($to)],
        $errors
    );
    foreach ($viewRows as $row) {
        if (isset($buckets[$row['bucket']])) $buckets[$row['bucket']]['visits'] = (int)$row['value'];
    }
    $sources = ['signups'=>['blog_users','created_at'],'comments'=>['comments','created_at'], 'likes'=>['user_likes','created_at'], 'saves'=>['saved_posts','created_at'],'posts'=>['posts','created_at']];
    foreach ($sources as $metric=>[$table,$column]) {
        $group = pfGrouping('`'.$column.'`', $unit);
        $rows = pfSafeQuery($pdo, 'series_'.$metric, "SELECT $group bucket, COUNT(*) value FROM `$table` WHERE `$column` >= ? AND `$column` < ? GROUP BY bucket ORDER BY bucket", [pfTime($from),pfTime($to)],$errors);
        foreach ($rows as $row) {
            if (isset($buckets[$row['bucket']])) $buckets[$row['bucket']][$metric] = (int)$row['value'];
        }
    }
    return array_values($buckets);
}
function pfPerformance(PDO $pdo, string $key): array {
    $timezone = new DateTimeZone('Europe/Istanbul');
    $end = new DateTimeImmutable('now', $timezone);
    $specs = ['24h'=>['Son 24 saat','-24 hours','hour'], '7d'=>['Son 7 gün','-7 days','day'], '30d'=>['Son 30 gün','-30 days','day'], '3m'=>['Son 3 ay','-3 months','week'], '6m'=>['Son 6 ay','-6 months','week'], '1y'=>['Son 1 yıl','-1 year','month']];
    if (!isset($specs[$key])) $key='30d';
    [$periodName,$modify,$unit] = $specs[$key];
    $start = $end->modify($modify);
    $previousStart = $start->setTimestamp($start->getTimestamp() - ($end->getTimestamp() - $start->getTimestamp()));
    $errors=[];
    $tables=['signups'=>['blog_users','created_at'], 'posts'=>['posts','created_at'],'comments'=>['comments','created_at'],'likes'=>['user_likes','created_at'],'saves'=>['saved_posts','created_at']];
    $metrics=[];
    foreach ($tables as $name=>[$table,$column]) {
        $nowCount=pfMetric($pdo,$table,$column,$start,$end,$errors);
        $prevCount=pfMetric($pdo,$table,$column,$previousStart,$start,$errors);
        $metrics[$name]=['value'=>$nowCount,'previous'=>$prevCount,'change'=>pfPercent($nowCount,$prevCount)];
    }
    $nowViews = pfAggregateMetric($pdo, $start, $end, $errors);
    $previousViews = pfAggregateMetric($pdo, $previousStart, $start, $errors);
    $metrics['visits'] = ['value'=>$nowViews, 'previous'=>$previousViews, 'change'=>pfPercent($nowViews,$previousViews)];
    $visitors=pfSafeQuery($pdo,'unique_visitors','SELECT COUNT(DISTINCT ip_address) u FROM visitor_analytics WHERE visit_date >= ? AND visit_date < ?', [pfTime($start),pfTime($end)],$errors);
    $prevVisitors=pfSafeQuery($pdo,'prev_unique_visitors','SELECT COUNT(DISTINCT ip_address) u FROM visitor_analytics WHERE visit_date >= ? AND visit_date < ?', [pfTime($previousStart),pfTime($start)],$errors);
    $unique=isset($visitors[0]['u']) ? (int)$visitors[0]['u'] : null;
    $previousUnique=isset($prevVisitors[0]['u']) ? (int)$prevVisitors[0]['u'] : null;
    $metrics['unique']=['value'=>$unique,'previous'=>$previousUnique,'change'=>pfPercent($unique,$previousUnique)];
    $statusRows=pfSafeQuery($pdo,'status','SELECT status, COUNT(*) total FROM comments WHERE created_at >= ? AND created_at < ? GROUP BY status',[pfTime($start),pfTime($end)],$errors);
    $statuses=['pending'=>0,'approved'=>0];
    foreach($statusRows as $row){if(isset($statuses[$row['status']]))$statuses[$row['status']]=(int)$row['total'];}
    $series=pfSeries($pdo,$start,$end,$unit,$errors);
    $pageRows=pfSafeQuery($pdo,'top_pages', "SELECT page_path path, SUM(views) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth' GROUP BY page_path ORDER BY total DESC LIMIT 20",[pfTime($start),pfTime($end)],$errors);
    $pathTypeRows=pfSafeQuery($pdo,'path_types', "SELECT CASE page_type WHEN 'post' THEN 'Yazılar' WHEN 'filter' THEN 'Filtreler' WHEN 'category' THEN 'Kategoriler' WHEN 'home' THEN 'Ana sayfa' WHEN 'search' THEN 'Arama' WHEN 'page' THEN 'Sabit sayfalar' ELSE 'Diğer' END AS label, SUM(views) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth' GROUP BY label ORDER BY total DESC",[pfTime($start),pfTime($end)],$errors);
    $hourlyRows=pfSafeQuery($pdo,'hourly',"SELECT HOUR(hour_start) h, SUM(views) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth' GROUP BY h ORDER BY h",[pfTime($start),pfTime($end)],$errors);
    $hourly=array_fill(0,24,0);
    foreach($hourlyRows as $row) $hourly[(int)$row['h']] = (int)$row['total'];
    $heatRows=pfSafeQuery($pdo,'heatmap',"SELECT WEEKDAY(hour_start) day_of_week, HOUR(hour_start) hour_of_day, SUM(views) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_type <> 'auth' GROUP BY day_of_week, hour_of_day",[pfTime($start),pfTime($end)],$errors);
    $heat=array_fill(0,7,array_fill(0,24,0));
    foreach($heatRows as $row)$heat[(int)$row['day_of_week']][(int)$row['hour_of_day']] = (int)$row['total'];
    $topPosts=pfSafeQuery($pdo,'posts','SELECT p.id,p.title,p.slug,p.views,p.like_count,p.comment_count,p.save_count,p.created_at,c.name category FROM posts p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.views DESC, p.id DESC LIMIT 12',[],$errors);
    $categoryRows=pfSafeQuery($pdo,'categories','SELECT c.name, c.slug, COUNT(p.id) post_count, COALESCE(SUM(p.views),0) views, COALESCE(SUM(p.like_count),0) likes, COALESCE(SUM(p.save_count),0) saves FROM categories c LEFT JOIN posts p ON p.category_id = c.id GROUP BY c.id,c.name,c.slug ORDER BY views DESC LIMIT 12',[],$errors);
    $totals=pfSafeQuery($pdo,'totals',
        'SELECT COUNT(*) AS `posts`,
                COALESCE(SUM(`views`),0) AS `reads`,
                COALESCE(SUM(`like_count`),0) AS `likes`,
                COALESCE(SUM(`save_count`),0) AS `saves`
         FROM `posts`',
        [],$errors);
    $totalUsers=pfSafeQuery($pdo,'total_users','SELECT COUNT(*) total FROM blog_users',[],$errors);
    // Tarihsel karşılaştırma için ayrı alanlarda korunur; ana grafiklere dahil edilmez.
    $signupPageVisits=pfSafeQuery($pdo,'signup_visits',"SELECT COALESCE(SUM(views),0) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_path = '/signup'",[pfTime($start),pfTime($end)],$errors);
    $signinPageVisits=pfSafeQuery($pdo,'signin_visits',"SELECT COALESCE(SUM(views),0) total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? AND page_path = '/signin'",[pfTime($start),pfTime($end)],$errors);
    $postsCount=pfSafeQuery($pdo,'period_posts','SELECT COUNT(*) total FROM posts WHERE created_at >= ? AND created_at < ?', [pfTime($start),pfTime($end)],$errors);
    $peakHours=[];
    foreach($hourly as $hour=>$count){$peakHours[]= ['hour'=>$hour,'count'=>$count];}
    usort($peakHours,static fn($a,$b)=>$b['count']<=>$a['count']);
    return [
        'range'=>$key,'rangeLabel'=>$periodName,'ranges'=>array_map(static fn($a)=>$a[0],$specs),
        'start'=>pfTime($start),'end'=>pfTime($end),'previousStart'=>pfTime($previousStart), 'previousEnd'=>pfTime($start),
        'unit'=>$unit,'metrics'=>$metrics,'series'=>$series,'pageTypes'=>$pathTypeRows,'topPages'=>$pageRows,
        'hourly'=>$hourly,'heatmap'=>$heat,'peakHours'=>array_slice($peakHours,0,4),
        'commentsByStatus'=>$statuses,'topPosts'=>$topPosts,'categories'=>$categoryRows,
        'totals'=>$totals[0] ?? null,'totalUsers'=>$totalUsers[0]['total'] ?? null,
        'signupPageVisits'=>$signupPageVisits[0]['total']??null,'signinPageVisits'=>$signinPageVisits[0]['total']??null,
        'periodPosts'=>$postsCount[0]['total']??null,'errors'=>$errors,
        'generatedAt'=>$end->format('d.m.Y H:i:s')
    ];
}
