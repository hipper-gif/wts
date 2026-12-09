# 今の決まり（WTS）

> 2026-12-01 作成。CLAUDE.md・ADR-0001〜0018・事実台帳・`docs/tenants/`・調査の記録2本・設計書（`daily-report-schema-design.md`）と、実装（`wts/` の画面・API・`functions.php`・`includes/`・`config/`・`templates/`・`sql/`、`scripts/`・`ci/`）を読んでまとめた。画面は4組に分け、組ごとにコードを全文読みした（実機・スマホでは動かしていない）。
> 本番との突き合わせ（2026-12-01・読みのみ）: 本番5テナント（kinki＝Smiley・lino・fmb・verify2・demo）の画面・API・JS・CSS 144本は repo の HEAD（09c155d）と md5 が一致。開発環境も中身は同じ（改行の違いだけ）。本番にだけ残るファイルは「出し方」の節。DB は件数・表の形・`migration_history` を SELECT で確かめた。
> **今どう動くかは、この1枚が正。** 決定の記録（`docs/decisions/`）・CLAUDE.md・設計書・全画面点検の明細は経緯。食い違ったらこの1枚を直す。新しい決定の記録を出したら、同じコミットでこの1枚も直す。進み具合は `ROADMAP.md`。
> 根拠は〔ファイル 関数か行〕で付けた（ファイルは `wts/` からの位置。行は 09c155d のもの）。

## 何をする道具か

- 介護タクシーの運行管理。運転者がスマホで、日常点検→乗務前点呼→出庫→乗車記録→入庫→乗務後点呼→現金カウントを入れ、管理者が集金・記録簿・陸運局への年次報告・監査対応の帳票を出す。画面の名前は「スマルト」
- 1つのコードを会社ごとに置き、会社ごとの DB を `.env` で切り替える（テナント）。今の会社＝kinki（Smiley・`/Smiley/taxi/wts`）・lino（`/wts-tenants/lino`）・fmb（Fire Mountain Brothers・`/wts-tenants/fmb`）・demo（公開デモ）・verify2（開設の稽古用）〔`scripts/tenants.conf`〕
- 使われ方（2026-12-01 の本番 DB）: kinki は毎日使われている（乗車2,657件・出庫590件・今日も記録あり）。lino の最後の記録は 2026-10-16。fmb は開設（2026-09-25）後、記録0件
- 配車（HaiGO）は別の repo。WTS の DB に `dispatch_*` の表で同居し、WTS 側は運転者の配車設定4列（`users`）だけ持つ〔ADR-0006・0007〕。WTS の中の予約カレンダー（`calendar/`）は入口を隠してある（後述）

## ログインとセッション

- ログインは ID＋パスワード。照合するのは有効（`is_active=1`）な人だけ〔index.php 78-87〕
- 「ログイン状態を保つ」は最初から付いている。付けたままだと 90 日有効のトークンを出す。使うたびに入れ替えて期限を延ばし、合わないトークンは盗まれた扱いで消す。1人10台まで〔index.php・includes/remember_me.php〕
- セッションは会社ごとに分ける（cookie の名前・path・保存先の3つを配置パスから作る）＝ある会社でログインしたまま別の会社の URL を開いても入れない〔includes/session_boot.php wts_session_boot・ADR-0008〕
- 何もしないまま 8 時間でログアウト（`system_settings.session_timeout` で変えられる）。切れても「保つ」のトークンがあればその場で入り直す。開いたままの画面は `api/session_ping.php` でログインを保つ〔includes/session_check.php〕
- 保存は CSRF トークンを確かめる。ログイン画面だけは合わなくても止めない〔session_check.php validateCsrfToken・index.php 61-66〕
- 公開デモ（`.env` に `DEMO_LOGIN_ID` がある時だけ）はログイン画面を出さずに一般ユーザーで入る〔index.php 31-46・ADR-0009〕
- **守っていない所**: ログインの失敗回数の制限は画面の中だけ（サーバーは数えない）〔index.php 381-434〕

## だれが何をできるか（権限）

- 段階は `users.permission_level` の **Admin／User の2つだけ**。画面ごとに Admin かどうかを見ている〔index.php 94-95・session_check.php〕
- 役割の印: `is_driver`＝運転者の選択肢に出る／`is_caller`＝点呼者の選択肢に出る（「その他」で名前を手で入れることもできる）／`is_manager`＝運行管理者（苦情・指導監督・監査対応の帳票を開ける）／`is_mechanic`・`is_inspector`＝定期点検の点検者の選択肢・肩書きの表示
- Admin だけ: 前日より前の日の新規登録（点呼・日常点検）・過去日の記録の修正（理由つき）・出庫の削除・過去日の乗車記録の削除・日常点検の過去データ入力・全員分の入庫一覧・事故・年次報告・書類管理・データ管理・DB バックアップ・ユーザーの管理・免許等の期限警告〔functions.php canRegisterDailyRecordDate・canEditByDate ほか各画面〕
- 「本人の分だけ」に絞っているのは: 乗務前点呼と日常点検の削除・入庫の修正・入庫一覧の表示（User は自分の分）〔pre_duty_call.php 91・daily_inspection.php 71・api/edit_arrival_record.php・arrival_list.php 60〕
- **守っていない所**: User でも、他人の当日分を直せる・消せる所がある（乗務前点呼の修正、乗務後点呼の修正・削除、日常点検、乗車記録の修正・削除）。乗車記録の一覧は全員分が見える〔各画面の保存処理〕

## 日付の決まり（記録に共通）

- 新規の点呼・日常点検の日付は、未来日は誰も不可。今日と前日は誰でも、それより前は Admin だけ。決まりは1か所〔functions.php canRegisterDailyRecordDate・normalizeDutyCallDate／ADR-0016・0017〕
- 過去日（今日より前）の記録の修正は Admin だけで、理由が要る〔functions.php canEditByDate〕
- 過去日の点呼を新しく入れると、備考の頭に「【YYYY-MM-DD 事後登録】」が付く（日付は登録した日）。出庫画面から一緒に入れた過去日の入庫にも付く〔pre_duty_call.php 220-224・post_duty_call.php・functions.php registerArrivalRecord／ADR-0002 D13〕
- 印が付かないもの: 前日分の日常点検・入庫画面から直接入れた過去日の入庫・過去日の出庫と乗車記録（出庫と乗車記録は日付の範囲そのものを確かめていない）
- 物理削除は消す前に控えの表（`deleted_records_archive`）へ写す〔functions.php archiveRowsBeforeDelete〕。保存・削除の後は画面を出し直す（再読込で二重に保存しない）〔functions.php redirectAfterSuccessfulPost〕。日常点検の新規保存・出庫の保存は出し直していない
- 変更の記録（監査ログ）は全種類を1つの表 `inspection_audit_logs` に `record_type` つきで残す〔functions.php logAudit・ADR-0010〕。修正で変わった項目の前後の値を残すのは、日常点検・入庫・乗車記録。点呼の修正は項目を渡さずに記録する（前の値は残らない）〔pre_duty_call.php 181・post_duty_call.php 213〕

## 日常点検

- 1件＝点検者・車両・点検日の組（DB でも一意）〔daily_inspection.php 191・000_schema uk_vehicle_driver_date〕
- 新規で同じ組がもうある時は上書きせずに止め、「登録済みの記録を開く」を出す。直すのは記録を開いて「修正」を押した時だけ〔同 195-200・ADR-0017〕
- 必須7項目（フットブレーキ・パーキング・ブレーキ液・灯火・レンズ・空気圧・タイヤ損傷）は可か否を選ばないと登録できない（サーバーでも確かめる）。ほかの項目は空なら「省略」〔同 169-186〕
- 「否」があっても登録でき、出庫も止まらない
- 点検者は運転者（`is_driver`）だけ〔同 128-134〕
- メーターを入れると車両の現在メーターを更新する。下がる向きには更新しない。前回と大きく違う時の確認は画面だけ〔同 329-333・js/daily_inspection.js confirmMileage〕
- 別の日の下書きは使わない。「修正」で点検日は変えられない〔ADR-0013 決定5〕
- **守っていない所**: 安全上大事な項目を「否→可」に直す時の理由は画面で必須にしているだけで、サーバーは受け取らない〔daily_inspection.php 851〕

## 乗務前点呼・乗務後点呼

- 1件＝運転者・点呼日。運転者・点呼時刻・点呼者は必須。選んだ運転者が運転者の一覧にいるかをサーバーで確かめる〔pre/post_duty_call.php 128 付近・functions.php validateDutyCallInput〕
- アルコール測定値は最初から 0.000 が入る。空・数字以外・マイナスでは登録できない〔ADR-0014・functions.php validateDutyCallInput〕
- 必須の確認項目は、乗務前＝健康状態・運行前点検・免許証（全16項目）、乗務後＝健康状態・酒気薬物・事故違反・車両（全12項目）。付けないと登録できない（画面とサーバーの両方）〔functions.php getRequiredDutyCallChecks・ADR-0013〕
- **アルコールが 0 より大きくても登録は止めない。** 入力中は欄の下に、保存後は画面の上に赤い知らせ。ダッシュボードに直近7日の検出を1件ずつ最優先で出す。境目は1か所〔functions.php WTS_ALCOHOL_ALERT_ABOVE・isAlcoholDetected・ADR-0015〕。ダッシュボードの知らせはログインした全員に出る（運行管理者だけに絞っていない）〔dashboard.php 139-163〕
- 乗務前点呼の車両は保存時に推定する（その日の出庫→その日の日常点検→その日までの最後の入庫→最初の車両）〔pre_duty_call.php 191-217〕。乗務後点呼の車両はその日の最後の出庫から〔post_duty_call.php 162-166〕
- 今日の乗務後点呼は、今日の乗務前点呼が無いと登録できない（画面は開いた時点で知らせ、登録ボタンを出さない）。過去日は乗務前点呼が無くても入る〔post_duty_call.php 176-181・ADR-0012〕
- 今日の画面で、昨日の分が無い時は「昨日の分を入力する」を出す〔pre_duty_call.php 274-281・ADR-0012/0016〕
- 「修正」中は運転者と点呼日を変えられない（画面の止め。サーバーは送られてきた運転者・日の記録を直す）〔ADR-0016〕
- 削除: 乗務前は本人か Admin、乗務後は User なら当日分（本人かは見ない）。どちらも控えを取ってから〔pre_duty_call.php 81-105・post_duty_call.php 87-101〕
- 日常点検が無くても乗務前点呼は入る（順番はサーバーで確かめない）

## 出庫と入庫

- 出庫は運転者・車両・出発日があれば登録できる。乗務前点呼・日常点検が済んでいなくても出られる。止めるのは「その運転者が今日、別の車両で日常点検している」時だけ〔departure.php 132-134・225-238〕
- 選んだ車両に入庫の無い出庫が残っている時は、出庫画面に「前回の入庫」（日・時刻・メーター。メーターの既定は今回の出庫メーター）を出し、出庫と一緒に保存する。分からなければ「あとで登録する」で出庫だけ通す（入庫漏れはダッシュボードに残る）〔departure.php 160-222・ADR-0011〕
- その日1回目の出庫は、当日の乗務前点呼の車両をこの車両に揃え、先に入れた当日の乗車記録もこの出庫に紐づける〔departure.php 256-266〕
- 出庫の修正は当日分の時刻・天候・メーターだけ（画面から）。削除は Admin だけで、入庫が付いた出庫は消せない〔departure.php 54-67・81-118〕
- 入庫の保存は1か所（`registerArrivalRecord`。入庫画面と出庫画面の両方が呼ぶ）。出庫を選んだ時は、その出庫をロックして二重入庫を止め、運転者と車両は出庫に従い、入庫日時が出庫より前・入庫メーターが出庫メーターより小さい時は止める。走行距離＝入庫メーター−出庫メーター〔functions.php registerArrivalRecord〕
- 入庫を保存しても入庫画面にとどまる。今日の乗務後点呼がまだなら「乗務後点呼へ進む」を出す〔arrival.php 104-131・ADR-0011〕
- 入庫の修正（入庫一覧から）は理由が必須で、本人か Admin。修正の印（`is_edited` ほか）と前後の値を残す〔api/edit_arrival_record.php・ADR-0002 D16〕
- 車両の現在メーターは下がる向きには更新しない（出庫・入庫・点検・定期点検・車両編集とも）〔sql/025・各画面〕
- **守っていない所**: 出庫の修正の保存は、過去日のロックも本人かどうかもサーバーで確かめない〔departure.php 136-152〕。入庫の修正に日付のロックが無い（本人なら何日前でも直せる）。出庫を選ばない入庫も保存でき、その時は走行距離がメーターの全体の値になる〔functions.php 522・557〕（本番 kinki に2件）

## 乗車記録と運賃

- 必須は運転者・車両・乗車日・乗車地・降車地・運賃（10円刻み）・輸送分類・支払方法（既定は現金）。追加料金・利用券額（100円刻み）・障害者割引は折りたたみの中〔ride_records.php 82・929-1004〕
- 支払方法は現金・カード・その他の3つ〔ride_records.php 442・000_schema〕
- サーバーが合計＝運賃＋追加料金を出す。現金なら全額を現金額、カードなら全額をカード額、その他はどちらも0。1回の乗車を現金とカードに分けられない〔ride_records.php 85-88・189-192〕
- 利用券額・障害者割引は記録するだけで、合計から引かない
- その日に出庫があれば、いちばん新しい出庫に紐づき、車両は出庫に従う〔ride_records.php 91-100〕
- 修正: 当日分は誰でも、過去日は Admin＋理由。乗車日は変えられない。削除: User は当日分、過去日は Admin。経由地と本体の控えを取ってから〔ride_records.php 176-310〕
- 復路を作ると往路の運賃・追加料金・支払方法・割引・利用券額を写して開く〔js/ride_records.js 157-167〕
- 輸送分類の選択肢は、輸送分類の画面で有効にしたもの（並び順どおり）。一覧が空なら固定の7つ。乗車記録には分類の名前を文字で写して持つ（名前を変えても過去の記録は古い名前のまま）〔ride_records.php 419-441〕
- **守っていない所**: 運賃・追加料金が数字か・マイナスでないか・輸送分類が一覧にあるかを、サーバーは確かめない（画面の入力制限だけ）。乗車日の範囲も確かめない〔ride_records.php 68-82〕

## 売上と現金

- 売上・現金売上・カード売上の式は1か所（合計の欄が0より大きければそれ、無ければ運賃＋追加料金。現金額が空の古い記録は支払方法で全額を振る）。サンプル扱いの記録は外す〔functions.php wtsSqlRideRevenue・wtsSqlRideCash・wtsSqlRideCard・wtsSqlRideNotSample〕
- この式を使うのは、売上金確認の集計・運転者別、現金カウント、乗車記録の日次集計、ダッシュボード。**使っていない所**（別の式が残る）: 乗車記録の一覧の金額・売上金確認の乗車明細・運転日報〔ride_records.php 382・cash_management.php getRideBreakdown・templates/daily_report.php 171〕。乗車記録の日次集計・運転日報はサンプル扱いを外していない
- 基準おつりは 18,000円（5千円札1・千円札10・500円玉3・100円玉11・50円玉5・10円玉15）。決まりは1か所〔functions.php getCashBaseChange・getCashBaseTotal〕。ただし現金カウントの見出しとヘルプの「¥18,000」は直書き〔driver_cash_count.php 485・help.php 567〕
- **現金カウント**: 運転者か管理者が開ける。自分以外の運転者を選んで入れられる（運転者同士でも）。対象日は今日か過去（何日前でも）。複数日をまとめて数えられる（最長31日・基準おつりは期間に1回）。あるべき額＝18,000円＋期間の現金売上〔driver_cash_count.php・api/save_cash_count.php〕
- 合計はサーバーが枚数から計算し直す（画面の合計は使わない）〔functions.php calcCashCountTotal〕。期間が他の記録と重なる時は保存できない。同じ運転者・同じ最終日は1件で、2回目は上書き（控え・変更の記録なし）〔api/save_cash_count.php 124-177〕
- 差額があっても、メモが空でも保存は通る（画面が促すだけ）
- **集金管理（売上金確認）**: ログインしていれば誰でも開け、どの運転者・どの日の「集金済み」でも付け外しできる（権限の確認なし）。チェックは運転者×日で1つ。画面は「したい状態」を送る。変えた人と変更の記録を残す〔cash_management.php 8-76〕
- **利用券の請求**（寝屋川市 重度障害者(児)タクシー利用券）: 紙の様式どおり9段の料金＋その他。四半期は4月始まりの年度で区切る。計算は画面の中だけで、保存しない（再読込で消える）。乗車記録の利用券額とはつながっていない〔taxi_ticket_invoice.php〕

## 記録簿

- **事故**: Admin だけ。種別は交通事故・重大事故・ヒヤリハット・その他。発生日必須・未来日不可・車両と運転者は登録済みだけ・人数と損害額は0以上をサーバーで確かめる。削除は控えを取ってから（理由は聞かない）。集計は暦年。1件ごと・年ごとの事故報告書を出せる〔accident_management.php・templates/accident_report.php〕
- **定期点検**: ログインしていれば誰でも登録できる。画面の上に「登録済みの定期点検」（新しい順30件）を畳んで置き、押すと開いて直せる。項目は良好・要注意・不良・該当なし。総合結果は不良があれば不合格、要注意があれば条件付合格、該当なしは数えない（1か所）。結果が1つも無いと登録できない。未来日不可。次回点検日は種類に関係なく点検日の3か月後。車両の次回点検日はその車両の一番新しい点検に合わせる。直せるのは登録した日なら誰でも、翌日からは Admin＋理由。消せるのは Admin＋理由（記録と項目の両方を控える）。整備事業者名の初期値は全社「スマイリーケアタクシー」〔periodic_inspection.php・ADR-0018〕
- **指導監督記録**: Admin と運行管理者。種別7つ・結果4つは DB で縛る。サーバーの入力検査は無い。削除は Admin で控えを取ってから〔supervision_records.php〕。本番は3社とも0件（紙か未実施かは未確認＝facts F11）
- **苦情**: Admin と運行管理者。削除は Admin で控えを取ってから。修正は変更の記録を残さない〔complaint_records.php〕
- **院内介助**: お金の項目は無い（日時・利用者名・担当・施設・備考）。登録と修正は誰でも、削除は Admin で控えを取ってから〔hospital_assistance_logs.php〕

## 帳票と年次報告

- **運転日報**（印刷）: 運転者×日。「全員」はその日に出庫のある運転者。売上は日報の中の独自の式。経費は入庫記録から、回送距離＝入庫メーター−出庫メーター−乗車ごとの距離の合計。事故は載せない〔templates/daily_report.php〕
- **点呼記録簿・日常点検記録**: 月ごと。日常点検記録は車両を選んだ時だけ開ける〔templates/roll_call_record.php・inspection_record.php〕
- **帳票を開ける人**（運転日報・点呼記録簿・日常点検記録）: Admin と運行管理者は全員分。それ以外は自分の分（driver_id＝自分）だけで、「全員」と車両単位の月次は開けない〔includes/session_check.php canViewDriverRecords・templates/〕
- **監査対応**（Admin と運行管理者）: 今月と先月の、免許等の期限切れ人数・点呼の実施率・日常点検の実施率・書類の期限切れ件数を出し、帳票を開く。チェックリストの「指導監督＝紙ベースで管理」「定期点検＝システムで管理可能」は固定の文言〔document_generator.php〕
- **年次報告（陸運局）**: Admin だけ。年度は4月始まりで始まった年で呼ぶ。期限は翌年5月31日。走行距離・輸送実績・事故件数は年度の期間で集計（ヒヤリハットは件数に入れない）。車両数・従業員数・第21号の内訳は年度に関係なく今日時点の数。第4号・第21号を書き出すとその年度を「作成中」にする。状態は未作成・作成中・確認中・提出済みで、提出済みは画面から戻せない。提出先の運輸支局は会社ごとの設定（未設定なら大阪）〔annual_report.php・config/tenant.php 65-73〕
- 未提出の警告はダッシュボードに出す（開いた時の年度1つ・期限超過／14日以内／31日以内／4〜5月）。WTS の利用開始日（`wts_start_date`→最初の乗車記録の日→最初のユーザーの作成日）より前に終わった年度は出さない。役割で絞らない〔dashboard.php 270-346〕

## 書類管理

- Admin だけ（画面・アップロード・削除・ダウンロード・プレビュー・期限一覧の受け口）。置き場は `uploads/documents/年/月/`、PDF・JPG・PNG で 10MB まで。`uploads/` は直接開けず、ログインを通して配る〔document_management.php・api/document_upload.php・uploads/.htaccess〕
- 削除は「使っていない」の印を付けるだけでファイルは残る（理由・控え・変更の記録なし）。登録後に題名・期限を直す手段は無い〔api/document_delete.php〕
- 期限の警告は3か所で数え方が違う（画面の帯＝期限切れ／30日以内、ダッシュボード＝期限切れ／7日以内、期限一覧の受け口＝7日・30日。受け口はどこからも呼ばれていない）
- 本番は3社とも0件

## ダッシュボード

- 開いた時に警告を作り、ログインした全員に同じ一覧を出す: 当日の乗務前点呼の無い運転者の乗車記録／直近7日の点呼のアルコール検出（最優先）／車検満了60日以内（切れていれば最優先）／18時を過ぎても入庫していない車両／前日以前の入庫漏れ／書類の期限／年次報告の未提出。免許・健診・適性診断の期限は Admin にだけ〔dashboard.php 116-350・api/dashboard_alerts.php 202〕
- 最優先の警告がある時は、通知が使える端末で通知を出す（iPhone の Safari で通知が無い時は出さない）
- `api/dashboard_alerts.php` も警告（乗務後点呼漏れ直近30日など）を作るが、画面は5分ごとに読むだけで表示に使っていない〔dashboard.php 718-726〕
- 予約カレンダー（`calendar/`）への入口は「開発中のため非表示」で隠してある。URL を打てばログインを通って開ける〔dashboard.php 565-575〕

## オフライン（PWA）

- 使う Service Worker は `sw.js.php` だけ（`sw.js` は古い版でどこからも登録されていない）〔includes/unified-header.php 900・index.php 341〕
- 画面と API の応答は、通信が通る時に端末へ保存し、切れた時はそれを出す。**保存（送信）はオフラインでは溜めない**＝電波が無い所で入れた記録は送れない〔sw.js.php networkFirstStrategy〕
- `api/sync_offline_data.php`（現金カウントを日付ごとに上書きする受け口）は、どこからも呼ばれていない
- 自前の JS・CSS は URL に更新時刻を付ける（端末に古いファイルが残っても新しいほうを読む）〔functions.php wtsAssetUrl・ADR-0013 決定6〕

## ユーザー・運転者台帳

- ユーザー管理は Admin だけ。職務の印（運転者・点呼者・点検者・運行管理者・整備者）を1つ以上付ける。「削除」は無効にするだけ。自分自身の無効化・降格・削除はできない。ログインID は重複不可。パスワードは Admin が誰の分でも変えられる（長さの決まりなし）。変更は監査ログに残る〔user_management.php〕
- 職務の印はログインした時点の値を覚える（変えてもログインし直すまで効かない）〔includes/remember_me.php 186-190〕
- **守っていない所**: ログイン中の人を無効にしても、セッションが切れるまで（既定8時間）使える〔session_check.php getCurrentUser〕
- 運転者台帳の正本は `users` の追加項目（免許・乗務員証・介護資格・健診・適性診断・雇入日）。入力はユーザー管理、一覧（`driver_roster.php`）は見るだけで Admin と運行管理者。期限の色分けは免許・次回健診・次回適性診断の3つ（30日以内で黄・過ぎたら赤）。「次回」の日付は人が入れる〔driver_roster.php・ADR-0003〕。本番 kinki は運転者4名のうち免許期限2名・雇入日／健診／適性診断0名、生年月日の誤り1名（2026-12-01）
- 配車（HaiGO）用の4項目は運転者の時だけ保存する〔user_management.php・ADR-0007〕

## 車両・場所・事業者設定

- 車両管理・場所管理は Admin と運行管理者。車両番号は有効な車両の中で重複不可。「削除」は無効にするだけで、その日に出庫がある車両は消せない。無効にした車両を画面から戻す道は無い。走行距離の欄に触らなければ今の値を残す（手で入れれば下げることもできる）。車検満了60日前から黄〔vehicle_management.php〕
- 場所の種別は7つ（病院・診療所・介護施設・自宅・駅・薬局・その他）。削除は無効にするだけ〔location_management.php〕
- 会社情報は Admin だけ。運輸支局名は空に戻せない〔company_settings.php 58-63〕
- 画面の名前と色は `system_settings` の `system_name`・`theme_color`（無ければ「福祉輸送管理システム」）。`system_name` を変える画面は無く、入れるのは開設スクリプトだけ〔config/tenant.php getTenantSettings〕。本番は kinki・lino が「スマルト」、fmb が「にっこにっこケアタクシー 運行管理」
- 自動ログアウトまでの時間は Admin がシステム設定で 30分〜8時間から選ぶ〔master_menu.php 45-60〕
- **データ管理**（Admin）: 7種類の記録に期間を決めて「サンプル」の印を付け外しする（件数を確かめてから実行の2段階）。「本番運用開始日」より前は全部サンプル扱い。サンプルの削除は「削除」と打ってから、子の記録まで控えて1回の処理で消す〔data_management.php〕
- **DB バックアップ**（Admin・マスターメニュー）は全表・全列を JSON で落とす（パスワードの暗号化した値も入る）〔api/backup.php〕
- マスターメニューの押せる項目: Admin＝ユーザー・システム設定・会社情報・輸送分類・DB バックアップ・データ管理・書類管理・事故／Admin と運行管理者＝苦情・指導監督・帳票／全員にリンク＝車両・場所・院内介助・利用券請求（車両・場所は押すと戻される）〔master_menu.php〕

## テナント・DB の変え方・出し方

- テナントごとにフォルダと DB。`.env` に DB_HOST・DB_NAME・DB_USER・DB_PASS・APP_BASE_PATH（デモだけ DEMO_LOGIN_ID）。APP_BASE_PATH が無いと Smiley として動く〔config/database.php・tenant.php 70〕
- エラーログは全テナントが同じファイルに書く〔wts/.user.ini〕
- DB の変更は `wts/sql/` の連番 SQL（今は 003〜029）。`migration_history` に success と記録されたものは流さない。1本失敗したら後ろは流さない。checksum は残すが照合しない〔sql/run_migration.php〕。本番 kinki・lino・fmb は 029 まで適用済み（2026-12-01）
- 空の DB の土台は `sql/tenant_base/000_schema.sql`＋`001_seed.sql`。開設時に連番を全部「済」として登録する（`--baseline`）〔ADR-0004・0005〕。**今の土台には 028 の控えの表（`deleted_records_archive`）が入っていない**（不具合・ROADMAP）
- **出し方**: push → Xサーバーの CI が `wts/` の全 PHP を php8.1 で構文検査（パスワードの直書き・display_errors は注意だけ）→ 緑なら開発環境へ rsync（消えたファイルは消さない・SQL は流さない）〔ci/check.sh・ci/deploy.sh〕
- 本番（kinki を含む全テナント）は手元から `bash scripts/deploy_all_tenants.sh`。配る元は**手元の作業フォルダの `wts/`**。配る前に検証用の置き場で主要画面を描いて JS の構文を確かめ、通らなければ配らない。各社へ tar を上書きで広げ（`.env`・`uploads` は残す。消えたファイルは残る）、未適用の連番 SQL を流す（失敗しても「警告」と出すだけで成功扱い）〔scripts/deploy_all_tenants.sh〕
- 本番にだけ残るファイル（repo から消したが配布が消さない）: `includes/cash_daily.php`・`cash_monthly.php`・`cash_reports.php`・`cash_settings.php`（5テナント）・`js/cash-mobile.js`（lino）・`tools/` の JSON 2本（2026-12-01 の md5 比較）
- **開設**: `create_tenant_db.py <ID> --apply`（XServer API で DB を作り、共有ユーザー `twinklemark_taxi` に権限を足す）→ `provision_tenant.sh`（コードは**サーバー上の Smiley 本番フォルダから**写し、土台だけ repo から送る。空 DB なら土台→初期データ→baseline。`system_name`・利用開始日を入れ、`admin` を乱数パスワードで作る）。運用中の会社に再実行すると `.env` と admin のパスワードを書き直す〔scripts/create_tenant_db.py・provision_tenant.sh・docs/tenants/README.md〕
- **公開デモ**: 専用の DB ユーザー・一般ユーザーで自動ログイン・毎朝 4:20 に作り直し（全表を消して base を流し、`tools/demo_seed.php` で今日基準の架空データ）〔scripts/demo/reset_demo.sh・ADR-0009〕。**今のデモの DB は 024 までの形**（025〜029 が入っていない）＝base を取り直していない（ROADMAP）
- **バックアップ**: Windows の PC のタスク（どの端末かは見ていない）が毎日 2:00 に `scripts/backup_wts.bat`→`backup_wts.sh` で `tenants.conf` の全 DB を mysqldump し NAS に30日分（2026-12-01 のログは5社とも成功）。サーバーの cron でも HaiGO 側の `backup_wts_db.sh` が 1:45 に動いている〔scripts/backup_wts.sh・サーバー crontab〕
- 他社への使い方マニュアルは `docs/manual/` の原稿から会社ごとに作り、`/wts-tenants/<ID>/manual/` に置く（パスワードは書かない）〔docs/manual/build.py・deploy.sh〕

## 書いていないこと（見ていない）

- 予約カレンダー（`calendar/`）の中身・`includes/historical_daily_inspection.php` の細部・`js/ui-interactions.js`
- 実機（スマホ）での見え方・押しやすさ。オフライン時の実際の動き
- 本番のデータで各「守っていない所」が実際に起きているか（件数を見たのは本文に書いた分だけ）
