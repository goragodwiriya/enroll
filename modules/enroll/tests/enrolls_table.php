<?php
require __DIR__.'/harness.php';
Harness::boot(__DIR__);

$admin = Harness::login(1, 'can_manage_enroll,can_config', 1);
$member = Harness::login(5, '', 0);
$p = Harness::PREFIX;

// ผู้สมัคร 5 คน: ระดับ 1 จำนวน 3, ระดับ 4 จำนวน 2
$rows = [
    [1, 1, 'E690001', 'กานดา ใจงาม', '{"GPA":3.90}', 1, 0, '2026-01-01 09:00:00'],
    [2, 1, 'E690002', 'ขจร ยอดเยี่ยม', '{"GPA":2.50}', 2, 1, '2026-01-02 09:00:00'],
    [3, 1, 'E690003', 'คมสัน ตั้งใจ', '{"GPA":3.10}', 0, 2, '2026-01-03 09:00:00'],
    [4, 4, 'E690004', 'งามพิศ เรียนดี', '{"GPA":3.50}', 4, 0, '2026-01-04 09:00:00'],
    [5, 4, 'E690005', 'จรัส แสงทอง', '{"GPA":2.80}', 0, 3, '2026-01-05 09:00:00']
];
foreach ($rows as $r) {
    $stmt = Harness::$pdo->prepare("INSERT INTO `{$p}_enroll`
        (`id`,`level`,`enroll_no`,`title`,`name`,`id_card`,`birthday`,`phone`,`email`,`nationality`,`religion`,
         `address`,`districtID`,`amphurID`,`provinceID`,`zipcode`,`parent`,`original_school`,`academic_results`,
         `created_at`,`link`,`result_plan`,`result_status`)
        VALUES (?, ?, ?, 1, ?, ?, '2012-01-01', '0800000000', 'a@b.c', 'ไทย', 'พุทธ',
         '1/1', 1010101, 10101, 101, '81000', ?, 'โรงเรียนเดิม', ?, ?, ?, ?, ?)");
    $stmt->execute([$r[0], $r[1], $r[2], $r[3], '110000000000'.$r[0],
        '{"father":{"name":"พ่อ '.$r[3].'","phone":"0811111111"},"mother":{"name":"","phone":""},"parent":{"name":"","phone":""}}',
        $r[4], $r[7], str_pad((string) $r[0], 32, 'z'), $r[5], $r[6]]);
}
Harness::$pdo->exec("INSERT INTO `{$p}_enroll_choices` (`enroll_id`,`no`,`plan_id`) VALUES
    (1,0,1),(1,1,2), (2,0,2), (3,0,3), (4,0,4),(4,1,5), (5,0,6)");

echo "\n=== สิทธิ์ ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', []);
Harness::check('ไม่ส่ง token → 401', ($r['code'] ?? 0) === 401);
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $member]);
Harness::check('สมาชิกทั่วไป → 403', ($r['code'] ?? 0) === 403);

echo "\n=== ตารางผู้สมัคร ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin]);
$d = $r['data'] ?? [];
Harness::check('อ่านตารางได้', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
Harness::check('ไม่ระบุระดับ → ใช้ระดับแรก และได้ 3 แถว', count($d['data'] ?? []) === 3, count($d['data'] ?? []).' แถว');
Harness::check('meta บอกจำนวนรวมถูกต้อง', ($d['meta']['total'] ?? 0) === 3, json_encode($d['meta'] ?? []));
$row = $d['data'][0] ?? [];
Harness::check('มีบาร์โค้ดในแถว', strpos($row['barcode'] ?? '', 'data:image/png;base64,') === 0);
Harness::check('วันที่เป็นค่าดิบ (หน้าเว็บจัดรูป)', preg_match('/^\d{4}-\d{2}-\d{2}/', (string) ($row['created_at'] ?? '')) === 1 && !isset($row['created_at_text']), $row['created_at'] ?? '-');
Harness::check('มีลิงก์พิมพ์และลิงก์แก้ไข', !empty($row['print_url']) && !empty($row['edit_url']));
Harness::check('ลิงก์แก้ไขไปหน้าใบสมัครของเจ้าหน้าที่ (/enroll) ไม่ใช่หน้าที่ผู้สมัครกรอก',
    ($row['edit_url'] ?? '') === '/enroll?id='.str_pad((string) $row['id'], 32, 'z'), $row['edit_url'] ?? '');
Harness::check('ไม่ส่ง academic_results ดิบออกไป', !array_key_exists('academic_results', $row));

echo "\n=== ตัวกรอง ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 4]]);
Harness::check('กรองระดับ 4 → 2 แถว', count($r['data']['data'] ?? []) === 2);
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'status' => 1]]);
Harness::check('กรองสถานะ = อนุมัติ → 1 แถว', count($r['data']['data'] ?? []) === 1);
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'status' => '']]);
Harness::check('สถานะว่าง = ทั้งหมด → 3 แถว', count($r['data']['data'] ?? []) === 3);
$meta = $r['data']['meta'] ?? [];
Harness::check('meta คืนค่าว่างสำหรับ "ทั้งหมด" (TableManager นำไปตั้ง select และ URL)', ($meta['plan'] ?? null) === ''
    && ($meta['status'] ?? null) === '' && ($meta['review'] ?? null) === '', json_encode(array_intersect_key($meta, array_flip(['plan', 'status', 'review']))));
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'status' => '0']]);
Harness::check('กรองสถานะ = รอดำเนินการ (0) → 1 แถว', count($r['data']['data'] ?? []) === 1 && ($r['data']['meta']['status'] ?? null) === 0,
    count($r['data']['data'] ?? []).' แถว');
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'plan' => 2]]);
Harness::check('กรองแผนที่ได้รับ = 2 → 1 แถว', count($r['data']['data'] ?? []) === 1);
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 4, 'plan' => 2]]);
Harness::check('แผนของระดับอื่นที่ค้างใน URL ถูกล้าง (ระดับ 4 + แผน 2 ของระดับ 1 → 2 แถว)', count($r['data']['data'] ?? []) === 2,
    count($r['data']['data'] ?? []).' แถว');
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'search' => 'ขจร']]);
Harness::check('ค้นหาชื่อได้', count($r['data']['data'] ?? []) === 1, json_encode($r['data']['meta'] ?? []));
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'search' => 'E690002']]);
Harness::check('ค้นหาเลขผู้สมัครได้', count($r['data']['data'] ?? []) === 1);

echo "\n=== เรียงลำดับตามผลการเรียน (ดึงค่าออกจาก JSON) ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'sort' => 'academic_value desc']]);
$values = array_column($r['data']['data'] ?? [], 'academic_value');
Harness::check('เรียงจากมากไปน้อยถูกต้อง', $values === [3.9, 3.1, 2.5], json_encode($values));
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'sort' => 'academic_value asc']]);
Harness::check('เรียงจากน้อยไปมากถูกต้อง', array_column($r['data']['data'] ?? [], 'academic_value') === [2.5, 3.1, 3.9]);

echo "\n=== ตัวเลือกและหัวคอลัมน์ ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1]]);
$f = $r['data']['filters'] ?? [];
Harness::check('มีตัวเลือกครบ 5 ตัวกรอง', isset($f['level'], $f['plan'], $f['status'], $f['result'], $f['review']), json_encode(array_keys($f)));
// ตัวกรองในตัวของ TableManager: ทุกตัวเลือกจาก API ต้องมีคอลัมน์ data-filter ชื่อเดียวกันในเทมเพลต (และกลับกัน)
$html = file_get_contents(Harness::appRoot().'templates/enroll/enrolls.html');
preg_match_all('/<th data-field="([a-z_]+)"[^>]*data-filter="true"/', $html, $filterColumns);
$filterFields = $filterColumns[1];
sort($filterFields);
$keys = array_keys($f);
sort($keys);
Harness::check('คอลัมน์ตัวกรองในเทมเพลตตรงกับ getFilters() ของ API', $filterFields === $keys, json_encode([$filterFields, $keys]));
Harness::check('ตัวกรองระดับชั้นและผลการเรียนไม่มี "ทั้งหมด" (ตารางแสดงทีละระดับ)',
    (bool) preg_match('/data-field="level"[^>]*data-show-all="false"/', $html) && (bool) preg_match('/data-field="result"[^>]*data-show-all="false"/', $html));
Harness::check('ตัวเลือกแผนเป็นของระดับที่เลือก', count($f['plan']) === 3, json_encode($f['plan'], JSON_UNESCAPED_UNICODE));
Harness::check('PHP ไม่เติม "ทั้งหมด" มาเอง', !in_array('ทั้งหมด', array_column($f['status'], 'text'), true));
$o = $r['data']['options'] ?? [];
Harness::check('มีตัวเลือกของ select ในแถว', isset($o['result_plan'], $o['result_status']));
Harness::check('ชื่อคอลัมน์ผลการเรียนตามที่เลือก', ($o['academic_label'] ?? '') === 'เกรดเฉลี่ยสะสม (GPA)', $o['academic_label'] ?? '');

echo "\n=== เปลี่ยนแผน/สถานะรายแถว ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'update', 'field' => 'result_status', 'ids' => [3], 'value' => '1']]);
Harness::check('เปลี่ยนผลการสมัครได้', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
Harness::check('บันทึกลงฐานข้อมูลจริง',
    Harness::$pdo->query("SELECT result_status FROM `{$p}_enroll` WHERE id=3")->fetchColumn() == 1);
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'update', 'field' => 'result_plan', 'ids' => [3], 'value' => '3']]);
Harness::check('เปลี่ยนแผนที่ได้รับได้', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'plan', 'id' => 3, 'value' => 7]]);
Harness::check('กำหนดแผนของระดับอื่นไม่ได้', empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'status', 'id' => 3, 'value' => 99]]);
Harness::check('สถานะที่ไม่มีอยู่จริงไม่ได้', empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $member, 'post' => ['action' => 'status', 'id' => 3, 'value' => 1]]);
Harness::check('สมาชิกทั่วไปเปลี่ยนไม่ได้', empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));

echo "\n=== ใบสมัครที่ระบบกันสแปมติดป้าย ===\n";
$flagged = Harness::$pdo->query("SELECT id FROM `{$p}_enroll` WHERE level = 1 ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET review = 'fast' WHERE id = ".(int) $flagged[0]);
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET review = 'honeypot,fast' WHERE id = ".(int) $flagged[1]);
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1]]);
$rows = $r['data']['data'] ?? [];
$texts = array_column($rows, 'review_text', 'id');
Harness::check('ใบปกติไม่มีป้าย ใบที่ติดป้ายบอกเหตุผล',
    ($texts[$flagged[1]] ?? '') === 'มีการกรอกช่องที่ซ่อนไว้, กรอกเร็วผิดปกติ' && count(array_filter($texts)) === 2,
    json_encode($texts, JSON_UNESCAPED_UNICODE));
Harness::check('ไม่ส่งค่า review ดิบออกไป', !isset($rows[0]['review']), json_encode(array_keys($rows[0] ?? [])));
Harness::check('ตัวกรองมีตัวเลือก "ต้องตรวจสอบ"', ($r['data']['filters']['review'][0]['text'] ?? '') === 'ต้องตรวจสอบ',
    json_encode($r['data']['filters']['review'] ?? null, JSON_UNESCAPED_UNICODE));
$r = Harness::call('\Enroll\Enrolls\Controller', 'index', ['token' => $admin, 'get' => ['level' => 1, 'review' => 1]]);
$ids = array_column($r['data']['data'] ?? [], 'id');
sort($ids);
Harness::check('กรองเฉพาะใบที่ต้องตรวจสอบ', $ids === array_map('intval', $flagged), json_encode($ids));
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $member, 'post' => ['action' => 'reviewed', 'ids' => $flagged]]);
Harness::check('สมาชิกทั่วไปยืนยันไม่ได้', empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'reviewed', 'ids' => $flagged]]);
Harness::check('เจ้าหน้าที่ยืนยัน "ตรวจสอบแล้ว" ได้หลายใบพร้อมกัน', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
Harness::check('ป้ายถูกล้าง', Harness::$pdo->query("SELECT COUNT(*) FROM `{$p}_enroll` WHERE review <> ''")->fetchColumn() == 0);

echo "\n=== ลบใบสมัคร ===\n";
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'delete', 'ids' => [5]]]);
Harness::check('ลบได้', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
Harness::check('แถวหายจากฐานข้อมูล', Harness::$pdo->query("SELECT COUNT(*) FROM `{$p}_enroll` WHERE id=5")->fetchColumn() == 0);
Harness::check('แผนที่เลือกของแถวนั้นถูกลบด้วย',
    Harness::$pdo->query("SELECT COUNT(*) FROM `{$p}_enroll_choices` WHERE enroll_id=5")->fetchColumn() == 0);

echo "\n=== การ์ดบนหน้าแรกของเจ้าหน้าที่ (api/index/dashboard ← hook initDashboardCards · ข้อมูลล้วน) ===\n";
$enrollCards = function ($token) {
    $r = Harness::call('\Index\Dashboard\Controller', 'index', ['token' => $token]);
    $cards = [];
    foreach ($r['data']['cards'] ?? [] as $card) {
        if ($card['title'] === 'จำนวนผู้ลงทะเบียน' || strpos((string) $card['url'], '/enrolls?level=') === 0) {
            $cards[] = $card;
        }
    }
    return $cards;
};
$cards = $enrollCards($admin);
Harness::check('การ์ดรวม + การ์ดทุกระดับชั้น (4 ใบ)', count($cards) === 4, json_encode(array_column($cards, 'title'), JSON_UNESCAPED_UNICODE));
Harness::check('การ์ดรวม: 4 คน ไม่มีลิงก์ (ตารางแสดงทีละระดับ)', ($cards[0]['value'] ?? '') === 4 && array_key_exists('url', $cards[0] ?? []) && $cards[0]['url'] === null
    && ($cards[0]['unit'] ?? '') === 'คน', json_encode($cards[0] ?? null, JSON_UNESCAPED_UNICODE));
Harness::check('นับจำนวนแต่ละระดับถูกต้อง (ระดับ 1 = 3, ระดับ 4 = 1)', ($cards[1]['value'] ?? '') === 3 && ($cards[2]['value'] ?? '') === 1,
    json_encode(array_column($cards, 'value')));
Harness::check('การ์ดระดับชั้นลิงก์ไปตารางของระดับนั้น', ($cards[1]['url'] ?? '') === '/enrolls?level=1', $cards[1]['url'] ?? '');
Harness::check('ไม่มีใบที่ต้องตรวจสอบ → บรรทัดล่างสีเขียว (ชิ้นส่วน: ป้าย + จำนวนดิบ)', ($cards[1]['hint'] ?? '') === [['text' => 'ต้องตรวจสอบ'], ['number' => 0]] && ($cards[1]['class'] ?? '') === 'positive',
    json_encode($cards[1] ?? null, JSON_UNESCAPED_UNICODE));
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET review = 'fast' WHERE id = 1");
$cards = $enrollCards($admin);
Harness::check('มีใบที่ต้องตรวจสอบ → นับและเป็นสีแดง', ($cards[1]['hint'] ?? '') === [['text' => 'ต้องตรวจสอบ'], ['number' => 1]] && ($cards[1]['class'] ?? '') === 'negative'
    && ($cards[0]['class'] ?? '') === 'negative', json_encode([$cards[0]['hint'] ?? null, $cards[1]['hint'] ?? null], JSON_UNESCAPED_UNICODE));
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET review = '' WHERE id = 1");
Harness::check('สมาชิกที่ไม่มีสิทธิ์จัดการการรับสมัคร ไม่เห็นการ์ดของโมดูลนี้', $enrollCards($member) === []);

echo "\n=== รายชื่อสำหรับสมาชิก (อ่านอย่างเดียว) ===\n";
$r = Harness::call('\Enroll\Applicants\Controller', 'index', ['token' => $member, 'get' => ['level' => 1]]);
Harness::check('สมาชิกทั่วไปดูได้', !empty($r['success']), json_encode($r, JSON_UNESCAPED_UNICODE));
$row = $r['data']['data'][0] ?? [];
Harness::check('ไม่มีเลขบัตร/เบอร์โทร/ลิงก์แก้ไข',
    !isset($row['id_card'], $row['phone'], $row['edit_url'], $row['link']), json_encode(array_keys($row)));
Harness::check('มีชื่อ แผนการเรียน และสถานะ', isset($row['name'], $row['plan_text'], $row['result_status_text']));
$r = Harness::call('\Enroll\Applicants\Controller', 'index', []);
Harness::check('ไม่ล็อกอิน → 401', ($r['code'] ?? 0) === 401);

echo "\n=== แจ้งผลการสมัคร (action notify) ===\n";
// ชุดทดสอบชี้ SMTP ไปพอร์ตที่ปิด อีเมลจึงส่งไม่สำเร็จเสมอ (ไม่มีอะไรออกไปจริง)
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET result_status = 1, email = 'a@b.c' WHERE id = 1");
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET result_status = 1, email = '', phone = '' WHERE id = 2");
Harness::$pdo->exec("UPDATE `{$p}_enroll` SET result_status = 0 WHERE id = 3");
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $member, 'post' => ['action' => 'notify', 'ids' => [1]]]);
Harness::check('notify: สมาชิกทั่วไป → 403', ($r['code'] ?? 0) === 403);
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'notify', 'ids' => []]]);
Harness::check('notify: ไม่เลือกรายการ → 400', ($r['code'] ?? 0) === 400);
$r = Harness::call('\Enroll\Enrolls\Controller', 'action', ['token' => $admin, 'post' => ['action' => 'notify', 'ids' => [1, 2, 3]]]);
$msg = $r['data']['actions'][0]['message'] ?? '';
Harness::check('notify: ส่ง 0 ข้าม 2 (ไม่มีอีเมล/รอดำเนินการ) ไม่สำเร็จ 1', !empty($r['success'])
    && strpos($msg, 'ส่งแล้ว 0') !== false && strpos($msg, 'ข้าม 2') !== false && strpos($msg, 'ไม่สำเร็จ 1') !== false, $msg);
$vars = \Enroll\Notify\Model::variables(\Kotchasan\DB::create()->first('enroll', ['id', 1]));
Harness::check('ตัวแปรแม่แบบมีผลการสมัคร', ($vars['STATUS'] ?? '') === 'อนุมัติ' && isset($vars['PLAN']), json_encode($vars, JSON_UNESCAPED_UNICODE));

$code = Harness::summary();
Harness::cleanup();
exit($code);
