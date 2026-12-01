# WTS（画面の名前＝スマルト）

介護タクシーの運行管理。日常点検・点呼・出庫・入庫・乗車記録・集金・法定の記録簿と帳票を、運転者がスマホ（PWA）で入れる。PHP + MySQL。1つのコードを会社ごとの DB と URL で分けて使う（マルチテナント）。Smiley 自社のほか、他社（Lino・Fire Mountain Brothers）に提供している＝**URL とパスは変えられない**（ADR-0001 D2）。

- 本番（Smiley）＝`https://tw1nkle.com/Smiley/taxi/wts/`。他社＝`https://tw1nkle.com/wts-tenants/<テナントID>/`。会社の一覧＝`scripts/tenants.conf`
- 開発環境＝`https://twinklemark.xsrv.jp/Smiley/taxi/wts/`（main の CI が緑になると自動で置かれる）
- DB＝`twinklemark_wts`（Smiley）・`twinklemark_wts<テナントID>`（他社）。置き場の決まり＝clio `knowledge/deploy-layout.md`

## 3つの問いの答えの場所

- 仕様（今どう動くか）＝ `docs/ima-no-kimari.md`
- 要件＝ `ROADMAP.md`（SPEC は無い。ADR-0001 D10 の「SPEC をこれから起こす」は未決のまま＝ROADMAP の要確認）
- 進捗＝ `ROADMAP.md`（済／未の印はここだけ。このファイルには進み具合を書かない）
- 入口の一覧＝ `docs/INDEX.md`

動きを変えたら、同じコミットで `docs/ima-no-kimari.md` を直す。大きな決定は `docs/decisions/` に新しい番号で足す（前の決定は書き換えない）。現場・他社から聞いた事実は `docs/facts.md`（他社ごとの事実は `docs/tenants/<ID>/facts.md`）。

## この repo での作業の決まり

- ROADMAP に無い改善は実装せず、ROADMAP に1行足して報告する（型＝clio `knowledge/spec-method.md`）
- **他社が使っている。** URL・パス・ログインの形を変えない。画面や DB を変えたら、全テナントに配るまで他社は古いまま（`scripts/deploy_all_tenants.sh`。配る前に、各社の `migration_history` と `wts/sql/` の差を見る＝`docs/tenants/README.md` §7）
- DB の形を変えるときは `wts/sql/` に次の番号の SQL を足し（データを変える SQL は2回流しても同じ結果になる書き方）、新しい会社の土台 `wts/sql/tenant_base/000_schema.sql` にも同じ変更を入れる
- 法定の記録（点呼・点検・入庫）は推定の値で埋めない。後から入れるときは備考に「【YYYY-MM-DD 事後登録】」と根拠を書く（ADR-0002）
- `session_start()` を新しく書くときは、先に `wts_session_boot()` を呼ぶ（ADR-0008）
- 人（社員）の全社の正本は Mneme、利用者は Xenia。WTS の `users`・利用者の表は例外として持つコピー（ADR-0003 D19・ADR-0001 D4）
- 出し方＝main に push すると Xサーバーの CI（`ci/check.sh`＝PHP の構文検査）が回り、緑なら開発環境へ置く（`ci/deploy.sh`）。本番（全テナント）は `bash scripts/deploy_all_tenants.sh` を手で。出す前に `git pull --rebase`、出したら commit と push
- 新しい会社を足す手順＝`docs/tenants/README.md`。公開デモ（`demo`）は作りが違う（ADR-0009）
- DB のパスワード・トークン・初期パスワードを repo に書かない（Mneme credentials か サーバーの `.env`）
- タスクの更新は clio `scripts/nicolio_client.py` で行う（トークンをこの repo に書かない）。タスクに紐づくコミットには `task:UUID`。共通の決まりは `~/CLAUDE.md`
