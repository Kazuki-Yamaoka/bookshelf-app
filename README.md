# プロジェクト名  
書籍レビューアプリ BookShelf  

# 概要  
- 目的  
    実務を想定したWebアプリケーション開発と、曖昧な要件から自ら仕様を設計しPMと詳細を詰めるプロセスを経験すること
    
- 実装機能  
    認証：　会員登録、ログイン、ログアウト  
    書籍管理：　書籍一覧（検索・絞り込み・並び替え・ページネーション）、書籍詳細、書籍登録（ISBN自動入力対応）  
    書籍操作：　書籍編集、書籍削除（認可・関連データ処理）  
    レビュー：　レビュー投稿、レビュー編集、レビュー削除（認可・関連いいね処理）  
    いいね・お気に入り：　レビューいいねトグル、お気に入り一覧、お気に入りトグル  
    ランキング・レポート：　ランキング表示（TOP10）、マイ読書レポート表示  
    ジャンル管理：　ジャンル一覧、ジャンル詳細、ジャンル登録、ジャンル編集、ジャンル削除  
    読書計画：　読書計画一覧（絞り込み）、読書計画作成、読書計画編集、読書計画完了、読書計画削除  
    通知・バッチ：　通知一覧、通知既読化、日次バッチ処理（期限切れ更新・リマインダー通知）  
    API：　書籍CRUD（一覧・詳細・作成・更新・削除、Sanctum認証・認可対応）  


# ER図
![ER図](ER.drawio.png)  

# 環境構築手順
Laravel環境構築  

1. ```git clone git@github.com:Kazuki-Yamaoka/bookshelf-app.git```
2. ```cd bookshelf-app```   

＊ MySQLは、OSによって起動しない場合があるのでそれぞれのPCに合わせて docker-compose.yml ファイルを編集してください。  

3. パッケージをインストール
    ```
        docker run --rm \
        -u "$(id -u):$(id -g)" \
        -v "$(pwd):/var/www/html" \
        -w /var/www/html \
        -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
        laravelsail/php82-composer:latest \
        composer install --dev
    ```
4. ```cp .env.example .env```
5. ```./vendor/bin/sail up -d```
6. ```./vendor/bin/sail artisan key:generate```
7. .env ファイルを開き、データベース接続情報が以下と一致していることを確認します。
    ```
    DB_CONNECTION=mysql
    DB_HOST=mysql
    DB_PORT=3306
    DB_DATABASE=laravel
    DB_USERNAME=sail
    DB_PASSWORD=password
    ```
8. ```sail npm install```  
     重要: sail npm install を実行する前に、必ずSailコンテナが起動していることを確認してください。
9. ```sail npm run dev```
10. ```sail artisan migrate --seed```  
    ※既存のデータベースをリセットしたい場合は以下を実行してください。  
    ```sail artisan migrate:fresh --seed```
11. 日次バッチ処理（スケジュール実行・テスト時の即時実行）

通常、以下の2つのバッチ処理は Laravel のスケジュール機能により自動で定期実行されます  

- **`reading-plans:mark-expired`（毎日 00:00 実行）**
  - 期日を過ぎた読書計画のステータスを「期限切れ（`expired`）」に更新する処理です（例：期限日が12/18の場合、12/19の00:00に更新されます）
- **`reading-plans:process-reminders`（毎日 20:00 実行）**
  - 読書計画の「期日3日前」「期日当日」「期日3日後」に対象ユーザーへリマインダー通知を作成する処理です

テストや動作確認として即時実行したい場合は、以下の2つのコマンドを順番に実行してください  

```bash
sail artisan reading-plans:mark-expired
sail artisan reading-plans:process-reminders
```

12. コマンド実行後の確認手順  
    1. ブラウザでアプリへアクセスし、以下のテストユーザー（山田太郎）でログインします  
       メールアドレス：yamada@example.com  
       パスワード：password  
    2. 画面右上ヘッダーのベルアイコンから 通知一覧 を開きます  
    3. 以下の3種類の通知（期限超過3日経過・当日・期限3日前）が表示されていればOKです  

       読書計画 — 期限超過 3 日経過  
       「リーダブルコード」の期限から 3 日が経過しました。読了済みなら完了登録、続けるなら期限を変更してください。 

       読書計画 — 本日が期限  
       「人を動かす」は本日が期限です。読了済みなら完了登録を、もう少し必要なら期限を変更してください。 

       読書計画リマインド — 期限まであと 3 日  
       「吾輩は猫である」の期限まで残り 3 日です。引き続き読書を進めましょう。  
         
       （※通知一覧では未読・既読に関わらず通知された日付の最新順で表示されます）  
    4. テストを実行して結果を確認します  
```sail artisan test```

# 使用技術
- PHP: 8.5.13
- Laravel: 10.50.3
- Composer: 2.10.3
- MySQL: 8.4.11
- Docker: 29.7.2
- Docker Compose: 5.5.0
- npm: 12.0.2
- Git: 2.53.0
  
# 作成者
山岡 一幾
  
# APIエンドポイント一覧
- GET /api/v1/books - 書籍一覧取得
- GET /api/v1/books/{books} - 書籍詳細取得
- POST /api/v1/books - 書籍登録
- PUT /api/v1/books/{books} - 書籍更新
- DELETE /api/v1/books/{books} - 書籍削除
  
# 開発環境URL
- 会員登録画面: http://localhost/register
- ログイン画面: http://localhost/login
- 書籍一覧画面: http://localhost/books
- ランキング画面: http://localhost/ranking
- 書籍登録画面: http://localhost/books/create
- お気に入り一覧画面: http://localhost/favorites
- ジャンル一覧画面: http://localhost/genres
- マイ読書レポート画面: http://localhost/reports
- 読書計画一覧画面: http://localhost/reading-plans
- 通知一覧画面: http://localhost/notifications
- Mysql : http://localhost:8080/
  