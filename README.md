# Learning e-portal results (report_eportal)

A Moodle 5.3 course report for a site acting as a 学習eポータル (learning e-portal,
ICT CONNECT 21 相互運用標準モデル Ver. 6.00). It shows MEXCBT and external tool (LTI)
results for a class, for one student, per question, and per school.

Part of the gakushu-e-portal suite. Every other suite plugin is optional:

| Plugin | What the report uses it for | Without it |
|---|---|---|
| `mod_mexcbt` | MEXCBT activities, 受検 status, 学習指導要領コード | MEXCBT section hidden |
| `tool_eportal_xapi` | study logs: attempt history, question analysis | those parts hidden |
| `tool_oneroster` | homeroom / subject class label | treated as a plain course |
| `ltisource_eportal` | user identifier (UUID), class and attendance number in downloads | columns omitted |

Gradebook grades of `lti` and `mexcbt` activities are always shown.

## Requirements

- Moodle 5.3 (`$plugin->requires = 2026100500`), PHP 8.3 or later.

## Installation

Copy the plugin to `public/report/eportal` and visit *Site administration > Notifications*.

## Pages

- **Class results** (`/report/eportal/index.php?id=<course>`), `report/eportal:view`.
  Sort links follow the site's name format: to sort by kana reading (五十音順), add
  `lastnamephonetic`/`firstnamephonetic` to *Alternative full name format*
  (`alternativefullnameformat`).
- **My results / student results** (`user.php`): students see only their own page
  (`report/eportal:viewown`). Hidden grades stay hidden.
- **Question analysis** (`item.php`): % correct per question from `answered` study logs,
  shown only when at least *Minimum students for analysis* students answered.
- **School results** (`category.php?id=<category>`), `report/eportal:viewcategory`:
  aggregates only, withheld below the same threshold.
- **Download**: `report/eportal:export`. The CSV format is UTF-8 without a byte order mark;
  for Excel choose the *Microsoft Excel (.xlsx)* format.

## Settings

- `report_eportal | showuuid` (default off): show the UUID column on screen.
- `report_eportal | itemanalysisminstudents` (default 5): privacy threshold.

## Not in 0.1.0

Parent view, homeroom-vs-subject access rules (future work in the spec), LRS queries, and a
report builder data source.

## 日本語

学習eポータル（相互運用標準モデル Ver. 6.00）としての Moodle 5.3 サイト向けの結果レポートです。
クラスの結果一覧（MEXCBT と外部ツールの評点・受検状況、学習指導要領コードでの絞り込み）、
児童生徒本人の結果、問題別の正答率、学校（カテゴリ）単位の集計を表示します。

- 児童生徒は自分の結果だけを閲覧できます。非表示の評点は表示されません。
- 問題別の正答率と学校単位の平均は、設定した人数（既定 5 人）以上が対象のときだけ表示します。
- ダウンロードには、ltisource_eportal がある場合に利用者識別子（UUID）・主所属クラス・出席番号が
  含まれます。Excel で開く場合は「Microsoft Excel (.xlsx)」形式を選んでください。
- 五十音順で並べ替えるには、管理者が「代替氏名表示形式」にフリガナ
  （lastnamephonetic / firstnamephonetic）を含めてください。

日本語の言語ファイルはリポジトリに含まれていません（開発用ドキュメント側で管理）。

## Licence

GNU GPL v3 or later. © 2026 Adam Jenkins <adam@wisecat.net>
