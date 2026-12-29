@echo off
cd /d "%~dp0"
echo Khoi dong AI Server (FastAPI - http://127.0.0.1:8000) ...
.\venv\Scripts\python.exe ai_server.py
pause
