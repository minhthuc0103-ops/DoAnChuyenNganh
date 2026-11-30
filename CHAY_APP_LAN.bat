@echo off
setlocal
title CHAY APP (CHIA SE MANG LAN) - QUAN LY PHONG TRO

rem ===== Chay app cho may khac CUNG WI-FI vao test chung (may nay la may chu) =====
rem XAMPP tu suy ra tu vi tri thu muc du an (...\xampp\htdocs\QuanLyPhongTro); neu khong dung thi dung C:\xampp
set "PORT=8000"
cd /d "%~dp0"
set "XAMPP=%CD%\..\.."
if not exist "%XAMPP%\php\php.exe" set "XAMPP=C:\xampp"
if not exist "%XAMPP%\php\php.exe" (
    echo [LOI] Khong tim thay XAMPP. Sua dong set "XAMPP=..." trong file nay.
    pause
    exit /b 1
)

echo ==========================================
echo   CHAY APP - CHIA SE CHO MAY KHAC CUNG WI-FI
echo ==========================================

rem --- 1. MySQL ---
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | find /I "mysqld.exe" >nul
if errorlevel 1 (
    echo [1/4] Dang bat MySQL...
    start "MySQL - dung dong cua so nay" /min "%XAMPP%\mysql\bin\mysqld.exe" --defaults-file="%XAMPP%\mysql\bin\my.ini" --standalone
    echo       Doi MySQL khoi dong 8 giay...
    timeout /t 8 /nobreak >nul
) else (
    echo [1/4] MySQL dang chay san.
)

rem --- 2. Kiem tra / sua database ---
echo [2/4] Kiem tra database...
call "%~dp0Database.bat" nopause
cd /d "%~dp0"

rem --- 3. Mo cong cho cac may CUNG MANG (ke ca Wi-Fi quan/cong cong). Chi cong %PORT%, chi cho may cung mang con (localsubnet) ---
netsh advfirewall firewall show rule name=QuanLyPhongTroLAN%PORT% >nul 2>&1
if errorlevel 1 (
    echo [3/4] Mo cong %PORT% tren tuong lua. Hay bam YES o hop thoai quyen quan tri...
    powershell -NoProfile -Command "Start-Process netsh -Verb RunAs -Wait -ArgumentList 'advfirewall firewall add rule name=QuanLyPhongTroLAN%PORT% dir=in action=allow protocol=TCP localport=%PORT% remoteip=localsubnet profile=any'"
) else (
    echo [3/4] Cong %PORT% da duoc mo san.
)

rem --- 4. May chu PHP nghe tren moi dia chi mang ---
set "MYIP="
for /f "usebackq delims=" %%I in (`powershell -NoProfile -Command "(Get-NetIPConfiguration).Where({ $_.IPv4DefaultGateway -and $_.NetAdapter.Status -eq 'Up' }, 'First').IPv4Address.IPAddress"`) do set "MYIP=%%I"

netstat -ano | findstr /R /C:":%PORT% .*LISTENING" >nul
if not errorlevel 1 (
    echo.
    echo [LOI] Cong %PORT% dang co chuong trinh khac chay. Hay dong cua so "PHP SERVER" cu
    echo       ^(neu bat bang CHAY_APP.bat thi no chi chay noi bo, khong chia se duoc^) roi chay lai file nay.
    pause
    exit /b 1
)
echo [4/4] Dang bat may chu PHP...
start "PHP SERVER LAN - DONG CUA SO NAY DE TAT APP" cmd /k "%XAMPP%\php\php.exe" -S 0.0.0.0:%PORT%

echo.
echo ==========================================
echo   XONG. May nay mo:   http://localhost:%PORT%/index.php
if defined MYIP (
echo   MAY KIA ^(cung Wi-Fi^) mo:   http://%MYIP%:%PORT%/index.php
) else (
echo   Khong lay duoc IP. Chay lenh ipconfig, tim dong IPv4 cua Wi-Fi, roi dua cho ban:
echo   http://IP-CUA-BAN:%PORT%/index.php
)
echo ==========================================
echo Neu may kia khong vao duoc: dam bao cung Wi-Fi, va mang Wi-Fi tren may nay la "Private"
echo ^(Settings ^> Network ^> Wi-Fi ^> Properties ^> Network profile: Private^).
echo Luu y: dang nhap Google, camera CCCD va link "Xem hoa don" trong email chi chay tren may nay.
echo.
start "" "http://localhost:%PORT%/index.php"
pause
