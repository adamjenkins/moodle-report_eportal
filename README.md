# Learning e-portal results (report_eportal)

## What it is

A Moodle course report for a site acting as a 学習eポータル (learning e-portal) under the
相互運用標準モデル Ver. 6.00 (ICT CONNECT 21, March 2026). It shows MEXCBT and external tool
(LTI) results for a class, for one student, per question, and per school (course category).
It is part of the 学習eポータル suite for Moodle:

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal): user identifier (UUID), roles and organisation codes for LTI launches
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster): OneRoster 1.2 roster import
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt): MEXCBT activity (LTI 1.3 launch and score return)
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi): study log (xAPI) sync
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal): this report
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home): portal home block
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures): generated test rosters and spec samples
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt): mock MEXCBT for testing
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs): mock learning record store for testing

## Status

**ALPHA.** Built and tested only against the suite's mock MEXCBT, mock LRS and generated
rosters. It has not been verified against the real MEXCBT, a real 校務支援システム (school
administration system) export or a real LRS, and it is not conformance-certified. Do not rely
on it for real student data yet.

## Requirements

- Moodle 5.3 (`$plugin->requires = 2026100500`).
- PHP 8.3 or 8.4.
- Every other suite plugin is optional. Gradebook grades of `lti` and `mexcbt` activities are
  always shown.

| Plugin | What the report uses it for | Without it |
|---|---|---|
| `mod_mexcbt` | MEXCBT activities, 受検 (taken) status, 学習指導要領コード (curriculum guideline codes) | MEXCBT columns, taken rate and school averages hidden |
| `tool_eportal_xapi` | study logs: attempt history, question analysis | those parts hidden |
| `tool_oneroster` | homeroom / subject class label | treated as a plain course |
| `ltisource_eportal` | user identifier (UUID), class and attendance number in downloads | columns omitted |

## Installation

1. Copy the plugin to `public/report/eportal` in your Moodle 5.3 code (for example
   `git clone https://github.com/adamjenkins/moodle-report_eportal.git public/report/eportal`).
2. Visit *Site administration > Notifications* and complete the upgrade.

## Configuration

1. *Site administration > Plugins > Reports > Learning e-portal results*:
   - *Show user identifier (UUID) on screen* (`report_eportal | showuuid`, default off). The
     UUID is always included in downloads when `ltisource_eportal` is installed.
   - *Minimum students for analysis* (`report_eportal | itemanalysisminstudents`, default 5):
     the privacy threshold for question analysis and school averages.
2. To sort students by kana reading (五十音順), add `lastnamephonetic` / `firstnamephonetic` to
   *Site administration > Users > Permissions > User policies > Alternative full name format*
   (`alternativefullnameformat`).
3. To give school administrators or board staff the school view, assign them a role with
   `report/eportal:viewcategory` in the school's course category (*Category > Permissions* or
   *Assign roles*).

## Pages

- **Class results** (`/report/eportal/index.php?id=<course>`): students × MEXCBT and external
  tool activities, with a 学習指導要領コード filter and groups. Every column sorts both ways;
  empty and hidden grades sort last. A MEXCBT test is *Not taken*, *In progress* (started but not
  handed in) or *Taken*; only *Taken* counts in the school view's taken rate.
- **My results / student results** (`user.php`): students see only their own page. Hidden
  grades stay hidden. Sortable by activity, type, status, grade and last update. For an external
  tool, *Last updated* is the date its grade was given.
- **Question analysis** (`item.php`): % correct per question from `answered` study logs, shown
  only when at least *Minimum students for analysis* students answered. Sortable by question,
  answers, correct answers and correct rate.
- **School results** (`category.php?id=<category>`): aggregates only, withheld below the same
  threshold; sortable and paged (50 courses per page). Averages leave out grade items and
  grades hidden in the gradebook unless the viewer has `moodle/grade:viewhidden` in that course.
  Each course's figures are cached (cache definition *School view figures per course*). They are
  refreshed when the course's grades, enrolments, role assignments, activities or MEXCBT results
  change, and otherwise at most 10 minutes later (for example after a permission override or a
  OneRoster class type change).
- **Download**: the class view as CSV, Excel or any enabled data format. The CSV format is UTF-8
  without a byte order mark; for Excel choose *Microsoft Excel (.xlsx)*.

## Capabilities

| Capability | Context | Default roles | What it allows |
|---|---|---|---|
| `report/eportal:view` | course | teacher, editing teacher, manager | class view, question analysis, any student's page in the course |
| `report/eportal:viewown` | course | student | own results only; also marks who counts as a student in the report |
| `report/eportal:export` | course | editing teacher, manager | download the class view |
| `report/eportal:viewcategory` | course category | manager | school (category) view, aggregates only |

## Known limitations

- The privacy threshold is best effort. It stops one small group from revealing one child's
  answers or score, but a user who can compare figures for overlapping groups (for example two
  groups that differ by one student) can still work out an individual result.
- Attempt history and question analysis come from study logs, which belong to the student, not
  to a course. They are matched by MEXCBT delivery ID and student only, so when the same
  delivery is used in two courses, a teacher sees their own students' attempts at that delivery
  wherever they were taken. This is a design decision.
- Not in 0.1.0: a parent view, homeroom-vs-subject access rules (future work in the spec),
  direct LRS queries, and a report builder data source.

## Privacy

The report stores no personal data. It displays data held by the gradebook and the other suite
plugins, which declare it in their own privacy providers. Table sort choices are kept in the
user's session only. Views are logged with the standard log event.

## Support

Report issues at https://github.com/adamjenkins/moodle-report_eportal/issues. Report security
problems privately as described in [SECURITY.md](SECURITY.md). Contributions: see
[CONTRIBUTING.md](CONTRIBUTING.md).

## Licence

GNU GPL v3 or later (see [LICENSE](LICENSE)). © 2026 Adam Jenkins <adam@wisecat.net>

---

# 学習eポータルの結果 (report_eportal)

## 概要

相互運用標準モデル Ver. 6.00（ICT CONNECT 21、2026年3月）の学習eポータルとして動作する
Moodle サイト向けのコースレポートです。MEXCBT と外部ツール（LTI）の結果を、クラス単位、
児童生徒単位、問題別、学校（コースカテゴリ）単位で表示します。Moodle 用の学習eポータル
プラグイン群の一部です。

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)：LTI 起動用の利用者識別子（UUID）・ロール・組織コード
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster)：OneRoster 1.2 名簿の取り込み
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt)：MEXCBT 活動（LTI 1.3 起動と得点の受け取り）
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi)：スタディ・ログ（xAPI）の同期
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal)：このレポート
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home)：ポータルのホームブロック
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures)：テスト用の生成名簿と仕様サンプル
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt)：テスト用の模擬 MEXCBT
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs)：テスト用の模擬 LRS

## 開発状況

**アルファ版です。** プラグイン群の模擬 MEXCBT・模擬 LRS・生成した名簿でのみ構築・テストして
います。実際の MEXCBT、実際の校務支援システムの出力、実際の LRS では検証しておらず、
適合性の認証も受けていません。まだ実際の児童生徒のデータには使わないでください。

## 動作環境

- Moodle 5.3（`$plugin->requires = 2026100500`）
- PHP 8.3 または 8.4
- 他のプラグインはすべて任意です。`lti` と `mexcbt` 活動の評定表の評点は常に表示します。

| プラグイン | このレポートでの用途 | ない場合 |
|---|---|---|
| `mod_mexcbt` | MEXCBT 活動、受検状況、学習指導要領コード | MEXCBT の列、受検率、学校単位の平均を表示しない |
| `tool_eportal_xapi` | スタディ・ログ：受検履歴、問題別の正答率 | その部分を表示しない |
| `tool_oneroster` | 学級（ホームルーム）／教科のクラスの表示 | 通常のコースとして扱う |
| `ltisource_eportal` | ダウンロードの利用者識別子（UUID）・主所属クラス・出席番号 | その列を出力しない |

## インストール

1. Moodle 5.3 のコードの `public/report/eportal` にプラグインを置きます（例：
   `git clone https://github.com/adamjenkins/moodle-report_eportal.git public/report/eportal`）。
2. 「サイト管理 > 通知」を開き、アップグレードを完了します。

## 設定

1. 「サイト管理 > プラグイン > レポート > 学習eポータルの結果」：
   - 「利用者識別子（UUID）を画面に表示する」（`report_eportal | showuuid`、既定はオフ）。
     ltisource_eportal がある場合、ダウンロードには常に UUID が含まれます。
   - 「集計に必要な最少人数」（`report_eportal | itemanalysisminstudents`、既定 5）：
     問題別の正答率と学校単位の平均のプライバシー保護のしきい値です。
2. 五十音順で並べ替えるには、「サイト管理 > ユーザ > パーミッション > ユーザポリシー >
   代替氏名表示形式」（`alternativefullnameformat`）にフリガナ（lastnamephonetic /
   firstnamephonetic）を含めてください。
3. 学校の管理職や教育委員会の職員に学校単位の表示を許可するには、学校のコースカテゴリで
   `report/eportal:viewcategory` を持つロールを割り当てます。

## 画面

- **クラスの結果一覧**（`/report/eportal/index.php?id=<コース>`）：児童生徒 × MEXCBT・外部ツール
  活動の一覧。学習指導要領コードとグループで絞り込めます。すべての列で昇順・降順に並べ替え
  でき、評点のないもの・非表示の評点は最後に並びます。MEXCBT の状況は「未受検」「受検中」（開始した
  が未提出）「受検済み」のいずれかで、学校別の受検率に数えるのは「受検済み」だけです。
- **自分の結果／児童生徒の結果**（`user.php`）：児童生徒は自分のページだけを閲覧できます。
  非表示の評点は表示されません。活動・種類・状況・評点・最終更新で並べ替えできます。外部ツールの
  「最終更新」は評点が付いた日時です。
- **問題別の正答率**（`item.php`）：`answered` のスタディ・ログによる問題ごとの正答率。
  「集計に必要な最少人数」以上が解答したときだけ表示します。問題・解答数・正答数・正答率で
  並べ替えできます。
- **学校別の結果**（`category.php?id=<カテゴリ>`）：集計値のみ。同じしきい値未満は表示しません。
  並べ替えとページ送り（1ページ50コース）ができます。平均には、評定表で非表示の評定項目・
  評点を含めません（そのコースで `moodle/grade:viewhidden` を持つ閲覧者を除く）。
- **ダウンロード**：クラスの結果一覧を CSV・Excel などの形式で出力します。CSV は BOM なしの
  UTF-8 です。Excel で開く場合は「Microsoft Excel (.xlsx)」形式を選んでください。

## ケイパビリティ

| ケイパビリティ | コンテキスト | 既定のロール | 許可される操作 |
|---|---|---|---|
| `report/eportal:view` | コース | 教師、編集権限のある教師、マネージャ | クラスの結果一覧、問題別の正答率、コース内の任意の児童生徒のページ |
| `report/eportal:viewown` | コース | 学生 | 自分の結果のみ。レポートで児童生徒として数える対象も示す |
| `report/eportal:export` | コース | 編集権限のある教師、マネージャ | クラスの結果一覧のダウンロード |
| `report/eportal:viewcategory` | コースカテゴリ | マネージャ | 学校（カテゴリ）単位の表示（集計値のみ） |

## 既知の制限

- しきい値によるプライバシー保護は完全ではありません。少人数の集団から特定の児童生徒の解答や
  得点が分からないようにしますが、重なり合う集団（たとえば1人だけ違う2つのグループ）の数値を
  比べられる利用者は、個人の結果を推定できます。
- 受検履歴と問題別の正答率はスタディ・ログによるもので、スタディ・ログはコースではなく
  児童生徒に属します。MEXCBT の配信 ID と児童生徒だけで照合するため、同じ配信を2つのコースで
  使うと、教師は自分の児童生徒がその配信をどのコースで受検した結果も閲覧できます。これは
  設計上の判断です。
- 0.1.0 にないもの：保護者向けの表示、学級と教科のクラスで異なるアクセス規則（仕様上の今後の
  課題）、LRS への直接の問い合わせ、レポートビルダーのデータソース。

## プライバシー

このレポートは個人データを保存しません。評定表と他のプラグインが保持するデータを表示するだけで、
それらのデータは各プラグインのプライバシープロバイダで宣言されています。表の並べ替えの選択は
利用者のセッションにのみ保存されます。閲覧は標準のログイベントで記録されます。

## サポート

不具合は https://github.com/adamjenkins/moodle-report_eportal/issues に報告してください。
セキュリティ上の問題は [SECURITY.md](SECURITY.md) の方法で非公開で報告してください。
貢献については [CONTRIBUTING.md](CONTRIBUTING.md) を参照してください。

## ライセンス

GNU GPL v3 以降（[LICENSE](LICENSE) を参照）。© 2026 Adam Jenkins <adam@wisecat.net>
