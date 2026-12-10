Option Explicit
Dim sh, php, worker, cmd
If WScript.Arguments.Count <> 2 Then WScript.Quit 2
php = WScript.Arguments(0)
worker = WScript.Arguments(1)
If InStr(php, Chr(34)) Or InStr(worker, Chr(34)) Or InStr(php, "%") Or InStr(worker, "%") Then WScript.Quit 3
Set sh = CreateObject("WScript.Shell")
cmd = Chr(34) & php & Chr(34) & " -f " & Chr(34) & worker & Chr(34)
sh.Run cmd, 0, False
