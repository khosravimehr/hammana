@echo off
setlocal
cd /d "%~dp0.." || exit /b 1
set "APP_ENV=local"
set "APP_DEBUG=false"
set "APP_URL=http://127.0.0.1:8096"
set "DB_CONNECTION=sqlite"
set "DB_DATABASE=%CD%\storage\app\private\zaryab-preview.sqlite"
set "DB_URL="
set "SMS_DRIVER=fake"
set "IDENTITY_A_DRIVER=fake"
set "IDENTITY_B_DRIVER=fake"
set "PAYMENT_DRIVER=fake"
set "MAIL_MAILER=array"
set "CACHE_STORE=database"
set "SESSION_DRIVER=database"
set "SESSION_COOKIE=zaryab_preview"
set "QUEUE_CONNECTION=sync"
set "PHP_CLI=C:\xampp\php\php.exe"
if not exist "%PHP_CLI%" set "PHP_CLI=php"
if not exist "%DB_DATABASE%" (
    echo Local preview database missing. No database changes made.
    exit /b 1
)
"%PHP_CLI%" -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php';if($app->configurationIsCached())exit(1);$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();exit(DB::connection()->getDriverName()==='sqlite' && DB::connection()->getDatabaseName()===getenv('DB_DATABASE') ? 0 : 1);" || exit /b 1
rem XAMPP's global upload directory may not be writable by the preview process.
set "PREVIEW_UPLOADS=%CD%\storage\app\private\preview-tmp"
if not exist "%PREVIEW_UPLOADS%\" mkdir "%PREVIEW_UPLOADS%" || exit /b 1
"%PHP_CLI%" -r "exit(is_writable(getenv('PREVIEW_UPLOADS')) ? 0 : 1);" || exit /b 1
cd public || exit /b 1
"%PHP_CLI%" -d "upload_tmp_dir=%PREVIEW_UPLOADS%" -d display_errors=0 -d display_startup_errors=0 -S 127.0.0.1:8096 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
