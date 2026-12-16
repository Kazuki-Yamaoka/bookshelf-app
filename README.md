# アプリケーション名  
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

# 環境構築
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
        composer require laravel/sail --dev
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
11. 日次バッチ処理実行
    ```
    sail artisan reading-plans:process-reminders
    sail artisan reading-plans:mark-expired
    ```
12. ```sail artisan test```  

# 使用技術（実行環境）
- PHP: 8.5.13
- Laravel: 10.50.3
- Composer: 2.10.3
- MySQL: 8.4.11
- Docker: 29.7.2
- Docker Compose: 5.5.0
- npm: 12.0.2
- Git: 2.53.0

# ER図
![ER図](ER.drawio.png)  

# APIエンドポイント一覧
- GET /api/v1/books - 書籍一覧取得
- GET /api/v1/books/{books} - 書籍詳細取得
- POST /api/v1/books - 書籍登録
- PUT /api/v1/books/{books} - 書籍更新
- DELETE /api/v1/books/{books} - 書籍削除

# URL
- 会員登録画面: http://localhost/register
- ログイン画面: http://localhost/login
- 書籍一覧画面: http://localhost/books（http://localhost/）
- ランキング画面: http://localhost/ranking
- 書籍登録画面: http://localhost/books/create
- お気に入り一覧画面: http://localhost/favorites
- ジャンル一覧画面: http://localhost/genres
- マイ読書レポート画面: http://localhost/reports
- 読書計画一覧画面: http://localhost/reading-plans
- 通知一覧画面: http://localhost/notifications
- Mysql : http://localhost:8080/
  
# 作成者
山岡 一幾