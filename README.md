# Stock Portfolio App

## 概要
複数の証券口座に分散している株式資産を一元管理するアプリです（仮想通貨向けアプリ構成を株用にコピーし、価格取得・銘柄同期を差し替えたリポジトリ）。

- 銘柄ごとの保有量
- 平均取得単価
- 現在価格
- 損益

を一画面で確認できます。

---

## 主な機能

- 取引履歴の登録（約定単価・数量）
- 銘柄ごとの資産集計
- 現在価格の取得（Stooq 遅延データ。`php artisan prices:update`）
- 損益の自動計算
- 取引所別の管理

---

## 使用技術

- Laravel
- PostgreSQL
- Inertia.js + React
- Stooq（銘柄コード `*.jp` / `*.us`、利用規約に従うこと）

---

## ER図

```mermaid
erDiagram
    users ||--o{ transactions : has
    exchanges ||--o{ transactions : has
    assets ||--o{ transactions : has
    assets ||--o{ asset_prices : has
