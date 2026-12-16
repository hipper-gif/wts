# WTS 一次記録インデックス（source manifest）

> **この文書の目的**: 判断・回答の前に、ここから現物へたどる。会話の要約・記憶で答えない。
> **載せるのは実在するファイルだけ。** まだ作っていないものの行は置かない。
> **網羅が要る問い**（「他社に何を約束したか」等）は、1文脈で全部要約せず、正本1つにつき1リーダーで全読み→集約する。

## 3つの問いの答えの場所（1つずつ）

| 問い | 答えの場所 | メモ |
|---|---|---|
| 仕様（今どう動くか） | `docs/ima-no-kimari.md` | 決定の記録（`docs/decisions/`）・`CLAUDE.md`・設計書・全画面点検の明細は経緯 |
| 要件（何を求められているか） | `ROADMAP.md` | SPEC は無い（ADR-0001 D10 の「SPEC を起こす」は未決＝ROADMAP の要確認）。GitHub Issues #74〜#76 は ROADMAP の行に写した |
| 進捗（どこまで進んだか） | `ROADMAP.md` | 済／未の印はここ以外に書かない。各社の開設チェックリスト・調査の「対応状況」は経緯 |

## 一次記録（判断・回答の前に読む）

| # | 正本 | 何が載っているか | 場所 |
|---|------|----------------|------|
| 1 | 決定台帳 | 決めたこと（経緯）。0001 baseline〜0018 定期点検の一覧・該当なし | `docs/decisions/` |
| 2 | 事実台帳 | 自社の運用・本番 DB の実査で分かった事実（F1〜F15） | `docs/facts.md` |
| 3 | テナント台帳 | 他社の開設手順（正本）・既知の未解決・通し稽古の記録 | `docs/tenants/README.md` |
| 4 | 他社ごとの事実・開設記録 | Fire Mountain Brothers（fmb）の聞いた事実（`facts.md`）と開設の記録（`checklist.md`＝開設時の経緯。残りは ROADMAP へ移した） | `docs/tenants/fmb/` |
| 5 | 3製品セット提供の引き継ぎ（経緯） | WTS・HaiGO・料金シミュレーターのセット提供の調査と論点（2026-09-24 処理済。今の手順は Clio `knowledge/taxi-bundle-tenant-runbook.md`） | `docs/tenants/bundle-handoff.md` |
| 6 | 調査の記録（経緯） | 点呼記録の乖離（2026-09-11・完了）／全画面点検の所見（2026-11-18・約280件・残りは ROADMAP へ） | `docs/investigations/` |
| 7 | 設計書（経緯） | 運行日報の手書き分のシステム化の設計案 | `docs/daily-report-schema-design.md` |
| 8 | 使う人向けの説明 | 導入先向けマニュアルの原稿と配り方（`docs/manual/`）・運転者向けガイド（`docs/driver-guide.md`／`.html`）・Lino 向け導入ガイド（`docs/lino-startup-guide.html`＝パスワード入りなので配り直さない）・導入の案内（`docs/introduction-guide.html`） | `docs/manual/` ほか |
| 9 | ヒアリングシート | 新しい会社に送る用紙と、読み取りの道具 | `docs/hearing-sheet.xlsx`・`docs/hearing-sheet.html`・`scripts/parse_hearing_sheet.py` |
| 10 | 実装 | 画面・API・DB の変更（連番 SQL・新しい会社の土台） | `wts/`・`wts/sql/`・`wts/sql/tenant_base/` |
| 11 | 出し方・開設の道具 | 全テナントへの配布・開設・会社の一覧・公開デモ・バックアップ | `scripts/` |
| 12 | 検査 | push ごとの CI（PHP の構文・お金・点呼・回送キロの決まりのテスト `tests/functions_test.php`）と開発環境への配置 | `ci/check.sh`・`ci/deploy.sh`・`tests/` |
| 13 | 要望の控え | GitHub Issues #74 ダッシュボード・#75 カレンダー・#76 変更時の届出書類（中身は ROADMAP の行に写した） | repo 外・GitHub `hipper-gif/wts` |
| 14 | 配車（HaiGO）の正本 | `dispatch_*` の表と配車の決まり（WTS の DB に同居） | repo 外・`haigo` repo |

## 読み漏れ検知のルール

- 網羅が要る問いに答える前に、上表の該当行を**全部**開いたか確認する。飛ばした行があるならその旨を明記する（silent cap を作らない）。
- 会話の要約・記憶で答えない。必ずこのインデックス経由で現物へ辿る。
- 他社とのやり取りの原文は repo に無い（Google Chat・メール等＝repo 外・要手動確認）。聞いた事実は `docs/tenants/<ID>/facts.md` に転記してから使う。
