from pathlib import Path
import subprocess
import sys

root = Path(__file__).resolve().parents[1]
def run(*args):
    subprocess.run(args, cwd=root, check=True)

run(sys.executable, 'tests/check_source.py')
for file in sorted(root.rglob('*.php')):
    if '.browser-venv' not in file.parts:
        run('php', '-l', file)
for file in sorted((root/'public_html').rglob('*.js')):
    run('node', '--check', file)
run(sys.executable, 'tests/smoke_php.py')
run(sys.executable, 'tests/browser_smoke.py')
run(sys.executable, 'tests/studio_browser.py')
