@echo off
REM Ganti TOKEN_ANDA dengan Token Push dari halaman /panel-harga/silinda
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0sync-silinda-to-vps.ps1" -VpsUrl "https://bidangkdp.my.id" -Token "8FtUsHP4Jnf2Y8fJtO8jROpQBWvClWV3stZ7u5sHEYhwzrT5"
