<?php
/**
 * お金・点呼・期限の決まりの最小テスト。素の PHP で動く（composer・本番 DB 不要。SQL は sqlite のメモリで確かめる）。
 * Xサーバー CI（ci/check.sh）が push ごとに回す。2026-12-16 新設・clio タスク e82b5265（devmap F1）
 *
 * 守るもの:
 *   - 乗車記録の金額（合計運賃・現金・カード）  calcRideAmounts
 *   - 売上の式（PHP 版と SQL 版が同じ答え・現金/カードの古い記録の扱い）  wtsRideRevenue・wtsSqlRideRevenue/Cash/Card
 *   - 回送キロ（日報と輸送実績報告書が同じ答え・入れ間違いのマイナスを隠さない）  wtsDeadRunKm
 *   - 現金カウントの合計と基準おつり  calcCashCountTotal・getCashBaseTotal
 *   - 点呼の必須項目・アルコール（ADR-0013/0014/0015）  validateDutyCallInput・isAlcoholDetected・wtsSqlAlcoholDetected
 *   - 登録できる日付・過去日の編集（ADR-0012/0016/0017）  normalizeDutyCallDate・canRegisterDailyRecordDate・canEditByDate
 *   - 入庫の日時の逆転・メーターの逆行を止める  registerArrivalRecord
 *   - 監査ログが種別つきで残る（ADR-0010）  logAudit
 * 数はこのファイルの中だけの作り物。
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/../wts/functions.php';

$fails = 0;
function check(string $what, $got, $want): void
{
    global $fails;
    if ($got === $want) {
        echo "ok   {$what}\n";
        return;
    }
    $fails++;
    echo "FAIL {$what}\n     期待: " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n     実際: " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n";
}
/** 例外の文（投げなければ 'ok'） */
function thrown(callable $f): string
{
    try { $f(); return 'ok'; } catch (InvalidArgumentException $e) { return $e->getMessage(); }
}

// ---------- 乗車記録の金額 ----------
check('現金: 運賃＋追加料金を現金に全額', calcRideAmounts('1500', '300', '現金'), ['fare' => 1500, 'charge' => 300, 'total_fare' => 1800, 'cash_amount' => 1800, 'card_amount' => 0]);
check('カード: カードに全額', calcRideAmounts('2000', '', 'カード'), ['fare' => 2000, 'charge' => 0, 'total_fare' => 2000, 'cash_amount' => 0, 'card_amount' => 2000]);
check('その他: 現金もカードも 0', calcRideAmounts('2000', null, 'その他'), ['fare' => 2000, 'charge' => 0, 'total_fare' => 2000, 'cash_amount' => 0, 'card_amount' => 0]);
check('運賃が空なら 0 円（登録は止めない）', calcRideAmounts('', '0', '現金')['total_fare'], 0);
check('マイナスの運賃は止める', thrown(fn() => calcRideAmounts('-500', '0', '現金')), '運賃は 0 以上の整数（円）で入力してください。');
check('数字でない追加料金は止める', thrown(fn() => calcRideAmounts('500', 'abc', '現金')), '追加料金は 0 以上の整数（円）で入力してください。');
check('小数の運賃は止める（1円未満は無い）', thrown(fn() => calcRideAmounts('500.5', '0', '現金')), '運賃は 0 以上の整数（円）で入力してください。');

// ---------- 売上の式（PHP 版と SQL 版を同じ行で比べる） ----------
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE ride_records (id INTEGER PRIMARY KEY, total_fare INTEGER, fare INTEGER, charge INTEGER, cash_amount INTEGER, card_amount INTEGER, payment_method TEXT, is_sample_data INTEGER)');
$rows = [
    // total_fare, fare, charge, cash, card, method, sample,  期待: 売上, 現金, カード
    [1800, 1500, 300, 1800, 0, '現金', 0, 1800, 1800, 0],
    [null, 1500, 300, null, null, '現金', 0, 1800, 1800, 0],      // 合計運賃の無い古い記録＝運賃＋追加料金・現金欄が空なら全額現金
    [0, 1500, null, null, null, 'カード', 0, 1500, 0, 1500],       // 合計運賃 0 は無いものとして扱う
    [2000, 1500, 300, 0, 2000, 'カード', null, 2000, 0, 2000],     // 合計運賃が入っていればそれを使う
    [3000, 3000, 0, 1000, 2000, '現金', 0, 3000, 1000, 2000],      // 現金・カードの欄が入っていればそれを使う
    [500, 500, 0, null, null, 'その他', 1, 500, 0, 0],             // サンプル
];
$ins = $db->prepare('INSERT INTO ride_records (total_fare, fare, charge, cash_amount, card_amount, payment_method, is_sample_data) VALUES (?,?,?,?,?,?,?)');
foreach ($rows as $r) $ins->execute(array_slice($r, 0, 7));
$sql = 'SELECT id, total_fare, fare, charge, ' . wtsSqlRideRevenue('r') . ' rev, ' . wtsSqlRideCash('r') . ' cash, ' . wtsSqlRideCard('r') . ' card FROM ride_records r ORDER BY id';
foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $i => $got) {
    [, , , , , , , $rev, $cash, $card] = $rows[$i];
    check("売上 行" . ($i + 1) . " SQL 版", [(int)$got['rev'], (int)$got['cash'], (int)$got['card']], [$rev, $cash, $card]);
    check("売上 行" . ($i + 1) . " PHP 版が SQL 版と同じ", wtsRideRevenue($got), $rev);
}
check('サンプルを外した売上の合計', (int)$db->query('SELECT SUM(' . wtsSqlRideRevenue() . ') FROM ride_records WHERE ' . wtsSqlRideNotSample())->fetchColumn(), 1800 + 1800 + 1500 + 2000 + 3000);

// ---------- 現金カウント ----------
check('基準おつり＝5千1枚・千10枚・500円3枚・100円11枚・50円5枚・10円15枚', getCashBaseTotal(), 5000 + 10000 + 1500 + 1100 + 250 + 150);
check('数えた枚数の合計', calcCashCountTotal(['bill_10000' => 2, 'bill_1000' => '3', 'coin_100' => 4, 'coin_1' => 7]), 20000 + 3000 + 400 + 7);
check('マイナスの枚数は 0 として数える', calcCashCountTotal(['bill_5000' => -1, 'coin_10' => 1]), 10);
check('知らない金種は数えない', calcCashCountTotal(['bill_2000' => 3]), 0);

// ---------- 点呼 ----------
$pre = ['alcohol_check_value' => '0.000', 'health_check' => '1', 'pre_inspection_check' => '1', 'license_check' => '1'];
check('乗務前: 全部そろえば測定値を返す', validateDutyCallInput('pre', $pre), '0.000');
check('アルコール測定値が空なら止める（ADR-0013）', thrown(fn() => validateDutyCallInput('pre', ['alcohol_check_value' => ''] + $pre)), 'アルコール測定値を入力してください。');
check('マイナスの測定値は止める', thrown(fn() => validateDutyCallInput('pre', ['alcohol_check_value' => '-0.01'] + $pre)), 'アルコール測定値を入力してください。');
$noLicense = $pre;
unset($noLicense['license_check']);
check('乗務前: 免許証の確認が無ければ止める', thrown(fn() => validateDutyCallInput('pre', $noLicense)), '必須の確認項目にチェックが付いていません: 「免許証」。確認してからチェックを付けてください。');
check('乗務後: 4項目とも要る', thrown(fn() => validateDutyCallInput('post', ['alcohol_check_value' => '0'])) !== 'ok', true);
check('0.000 は出ていない', isAlcoholDetected('0.000'), false);
check('0.001 でも出た（事業用は少しでも乗務させない・ADR-0015）', isAlcoholDetected('0.001'), true);
check('空・数字でない値は出たとしない（測り直しを促すのは入力の検査）', [isAlcoholDetected(''), isAlcoholDetected(null), isAlcoholDetected('abc')], [false, false, false]);
$db->exec('CREATE TABLE calls (v REAL)');
$db->exec('INSERT INTO calls VALUES (NULL), (0.0), (0.001), (0.15)');
check('SQL 版のアルコール判定が PHP 版と同じ', (int)$db->query('SELECT COUNT(*) FROM calls WHERE ' . wtsSqlAlcoholDetected('v'))->fetchColumn(), 2);

// ---------- 日付 ----------
$today = '2026-12-16';
check('点呼日: 正しい日付はそのまま', normalizeDutyCallDate('2026-12-15', $today), '2026-12-15');
check('点呼日: 未来は今日にする', normalizeDutyCallDate('2026-12-17', $today), $today);
check('点呼日: 形が違えば今日にする', [normalizeDutyCallDate('2026/12/15', $today), normalizeDutyCallDate('2026-02-30', $today), normalizeDutyCallDate('', $today)], [$today, $today, $today]);
check('前日は誰でも登録できる', canRegisterDailyRecordDate('2026-12-15', 'User', '2026-12-15'), true);
check('2日前は運転者は登録できない', canRegisterDailyRecordDate('2026-12-14', 'User', '2026-12-15'), false);
check('2日前でも管理者は登録できる', canRegisterDailyRecordDate('2026-12-14', 'Admin', '2026-12-15'), true);
check('今日の記録は誰でも直せる', canEditByDate(['ride_date' => $today], 'ride_date', 'User', $today)['can_edit'], true);
check('過去の記録は運転者は直せない', canEditByDate(['ride_date' => '2026-12-15'], 'ride_date', 'User', $today)['can_edit'], false);
check('過去の記録は管理者が理由つきで直せる', array_slice(canEditByDate(['ride_date' => '2026-12-15'], 'ride_date', 'Admin', $today), 0, 2), ['can_edit' => true, 'needs_reason' => true]);

// ---------- 入庫（DB は作り物。決まった順に答えを返すだけ） ----------
final class FakeStmt
{
    public function __construct(private FakePdo $pdo, private string $sql) {}
    public function execute(array $p = []): bool { $this->pdo->log[] = [$this->sql, $p]; return true; }
    public function fetch($mode = null) { return array_shift($this->pdo->answers); }
    public function fetchColumn() { return array_shift($this->pdo->answers); }
}
final class FakePdo
{
    public array $log = [];
    public function __construct(public array $answers = []) {}
    public function prepare(string $sql): FakeStmt { return new FakeStmt($this, $sql); }
    public function lastInsertId(): string { return '77'; }
}
$dep = ['driver_id' => 3, 'vehicle_id' => 4, 'departure_date' => '2026-12-15', 'departure_time' => '08:00:00', 'departure_mileage' => 10000];
$in = ['departure_record_id' => 9, 'driver_id' => 1, 'vehicle_id' => 1, 'arrival_date' => '2026-12-15', 'arrival_time' => '17:30', 'arrival_mileage' => 10120, 'fuel_cost' => '3000'];

$pdo = new FakePdo([$dep, 0]);
$r = registerArrivalRecord($pdo, $in, 5);
check('入庫: 走行距離＝入庫メーター−出庫メーター・運転者と車両は出庫に従う', $r, ['id' => 77, 'driver_id' => 3, 'vehicle_id' => 4, 'total_distance' => 120]);
$audit = array_values(array_filter($pdo->log, fn($l) => strpos($l[0], 'inspection_audit_logs') !== false));
check('入庫: 監査ログに種別 arrival で残す（ADR-0010）', [count($audit), $audit[0][1][1] ?? null], [1, 'arrival']);
check('入庫: 出庫より前の日時は止める', strpos(thrown(fn() => registerArrivalRecord(new FakePdo([$dep, 0]), ['arrival_date' => '2026-12-14'] + $in, 5)), '出庫日時') !== false, true);
check('入庫: メーターが出庫より小さければ止める', strpos(thrown(fn() => registerArrivalRecord(new FakePdo([$dep, 0]), ['arrival_mileage' => 9999] + $in, 5)), '入庫メーター') !== false, true);
check('入庫: 同じ出庫に2回目は止める', strpos(thrown(fn() => registerArrivalRecord(new FakePdo([$dep, 1]), $in, 5)), 'すでに入庫') !== false, true);
check('入庫: 出庫が消えていたら止める', strpos(thrown(fn() => registerArrivalRecord(new FakePdo([false]), $in, 5)), '見つかりません') !== false, true);

// ---------- 監査ログ（sqlite に同じ形の表を作って実際に入れる） ----------
$db->exec('CREATE TABLE inspection_audit_logs (id INTEGER PRIMARY KEY, inspection_id INTEGER, record_type TEXT, action TEXT, edited_by INTEGER, field_changed TEXT, old_value TEXT, new_value TEXT, reason TEXT, ip_address TEXT, user_agent TEXT)');
logAudit($db, 12, 'edit', 5, 'ride_record', [['field' => 'fare', 'old' => '1500', 'new' => '1800'], ['field' => 'charge', 'old' => '0', 'new' => '300']], '金額の訂正');
check('監査ログ: 変えた項目ごとに1行・種別つき', $db->query('SELECT record_type, field_changed, old_value, new_value, reason FROM inspection_audit_logs ORDER BY id')->fetchAll(PDO::FETCH_NUM), [
    ['ride_record', 'fare', '1500', '1800', '金額の訂正'], ['ride_record', 'charge', '0', '300', '金額の訂正'],
]);

// ---- 回送キロ（日報と輸送実績報告書の1か所） ----
check('回送: 走行 120km − 実車 85.5km = 34.5km', wtsDeadRunKm(120, 85.5), 34.5);
check('回送: メーターの値が文字でも計算する', wtsDeadRunKm('120', '0'), 120.0);
check('回送: 走行キロが分からなければ出さない', wtsDeadRunKm(null, 10), null);
check('回送: 実車キロを入れていない日は出さない', wtsDeadRunKm(120, null), null);
check('回送: 実車が走行より長いときは 0 に丸めず、マイナスのまま返す', wtsDeadRunKm(50, 60), -10.0);
check('回送: マイナスは要確認', [wtsDeadRunNeedsCheck(-10.0), wtsDeadRunNeedsCheck(0.0), wtsDeadRunNeedsCheck(null)], [true, false, false]);
$deadCopies = [];
foreach (['annual_report.php', 'templates/daily_report.php'] as $f) {
    $src = (string)file_get_contents(__DIR__ . '/../wts/' . $f);
    if (strpos($src, 'wtsDeadRunKm(') === false || preg_match('/\$total_distance\)?\s*-\s*\$total_ride_distance/', $src)) {
        $deadCopies[] = $f;
    }
}
check('回送: 日報と年報は wtsDeadRunKm を呼ぶ（引き算を書き写していない）', $deadCopies, []);

echo $fails === 0 ? "\nすべて通りました\n" : "\n{$fails} 件 失敗\n";
exit($fails === 0 ? 0 : 1);
