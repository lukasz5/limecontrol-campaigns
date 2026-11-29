#!/usr/bin/env python3
"""Build the deterministic ZIP imported by the LimeSurvey plugin manager."""
from hashlib import sha256
from pathlib import Path
from tempfile import TemporaryDirectory
from xml.etree import ElementTree
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

root = Path(__file__).resolve().parents[1]
plugin = root / 'LimeControlCampaigns'
version = ElementTree.parse(plugin / 'config.xml').findtext('./metadata/version')
name = f'{plugin.name}-{version}.zip'
dist = root / 'dist'
dist.mkdir(exist_ok=True)
files = {p.relative_to(plugin).as_posix(): p for p in plugin.rglob('*') if p.is_file()}
for path in ['README.md', 'README.en.md', 'docs/evaluation.md']:
    files[path] = root / path
files['LICENSE.txt'] = root / 'LICENSE'
with TemporaryDirectory(dir=dist) as tmp:
    archive = Path(tmp) / name
    with ZipFile(archive, 'w') as bundle:
        for key, source in sorted(files.items()):
            if source.is_symlink():
                raise ValueError(f'Unexpected symlink: {source}')
            item = ZipInfo(f'{plugin.name}/{key}', (2026, 11, 29, 0, 0, 0))
            item.create_system = 3
            item.external_attr = 0o100644 << 16
            bundle.writestr(item, source.read_bytes(), compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(archive) as bundle:
        assert bundle.testzip() is None
    digest = sha256(archive.read_bytes()).hexdigest()
    archive.replace(dist / name)
    checksum = Path(tmp) / 'SHA256SUMS'
    checksum.write_text(''.join(
        f'{sha256(path.read_bytes()).hexdigest()}  {path.name}\n'
        for path in sorted(dist.glob(f'{plugin.name}-*.zip'))
    ))
    checksum.replace(dist / 'SHA256SUMS')
print(f'{digest}  {name}')
