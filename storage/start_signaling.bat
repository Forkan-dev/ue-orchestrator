@echo off
cd /d "%~1"
start "Signaling_%~2" /B node "%~3" --player_port=%~2 --streamer_port=%~2 --sfu_port=%~4
