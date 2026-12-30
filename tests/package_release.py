from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED

root = Path(__file__).resolve().parents[1]
release = root / 'risepath-release.zip'
with ZipFile(release, 'w', ZIP_DEFLATED) as archive:
    for folder in ('public_html', 'risepath-phpmailer'):
        for file in sorted((root / folder).rglob('*')):
            if file.is_file():
                archive.write(file, file.relative_to(root))
    for name in ('risepath-cms-core.php', 'risepath-cms-shell.php','risepath-team.php','risepath-editor.php','risepath-studio.php','risepath-studio-view.php'):
        archive.write(root / name, name)
    for kind in ('cms', 'mail'):
        template = f'risepath-{kind}-config.example.php'
        archive.write(root / template, template)
        archive.write(root / template, template.replace('.example', ''))
with ZipFile(release) as archive:
    assert archive.testzip() is None
    assert 'public_html/.htaccess' in archive.namelist()
    print('Verified release:', len(archive.namelist()), 'files')
