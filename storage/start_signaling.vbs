Set WshShell = CreateObject("WScript.Shell")
WshShell.CurrentDirectory = WScript.Arguments(0)
command = "node """ & WScript.Arguments(1) & """ --player_port=" & WScript.Arguments(2) & " --streamer_port=" & WScript.Arguments(2) & " --sfu_port=" & WScript.Arguments(3)
WshShell.Run command, 0, False
