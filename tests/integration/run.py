#!/usr/bin/env python3
"""Run the planner through the native manager in a disposable local CE installation."""
import argparse
import contextlib
import hashlib
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tarfile
import tempfile
import time
import urllib.request
import zipfile

HERE = Path(__file__).resolve().parent
ARCHIVES = {
    "2f33d1d3f7a2ca2a0910ae7abd017838850949d7f0606c89ee885adfa6797c31": "6.17.19",
    "cf2df8f0269bfdf9aab10ee4da83b7e259ca3dc854da89ba570669f3c0d9985f": "7.11.0",
}

@contextlib.contextmanager
def running(command, log, **kwargs):
    with log.open("w") as out:
        proc = subprocess.Popen(command, stdout=out, stderr=out, **kwargs)
        try:
            yield proc
        finally:
            if proc.poll() is None:
                proc.terminate()
                proc.wait(timeout=30)


def retry(test, process):
    for _ in range(120):
        if process.poll() is not None:
            raise RuntimeError("Isolated server exited")
        try:
            if test():
                return
        except OSError:
            pass
        time.sleep(.25)
    raise RuntimeError("Timed out starting isolated server")

def run(archive, php, work, plugin, elections, upgrade_from=None):
    with archive.open("rb") as source_archive:
        version = ARCHIVES[hashlib.file_digest(source_archive, "sha256").hexdigest()]
    source = work / "src"
    source.mkdir()
    if zipfile.is_zipfile(archive):
        with zipfile.ZipFile(archive) as f:
            f.extractall(source)
    else:
        with tarfile.open(archive) as f:
            f.extractall(source, filter="data")
    tree, = source.iterdir()
    for sub in ["tmp/runtime", "tmp/assets", "tmp/upload", "upload/plugins", "upload/surveys"]:
        (tree / sub).mkdir(exist_ok=True, parents=True)
    db = work / "db"
    sock = str(work / "db.sock")
    db_tmp = work / "db-tmp"
    db_tmp.mkdir()
    tmp_arg = "--tmpdir=" + str(db_tmp)
    db_commit_options = ["--innodb-flush-log-at-trx-commit=2"]
    with (work / "db-install.log").open("w") as out:
        subprocess.run(["mariadb-install-db", "--no-defaults", "--datadir=" + str(db), tmp_arg, *db_commit_options, "--auth-root-authentication-method=normal"],
                       stdout=out, stderr=out, check=True)
    cli = ["mariadb", "--no-defaults", "--user=root", "--socket=" + sock]
    db_server = ["mariadbd", "--no-defaults", "--datadir=" + str(db), tmp_arg, *db_commit_options, "--socket=" + sock,
                 "--pid-file=" + str(work / "db.pid"), "--skip-networking"]
    with running(db_server, work / "db.log") as dbproc:
        retry(lambda: subprocess.run(cli + ["-e", "SELECT 1"], capture_output=True).returncode == 0, dbproc)
        subprocess.run(cli + ["-e", "CREATE DATABASE campaign_test CHARACTER SET utf8mb4"], check=True)
        cfg = tree / "application/config"
        shutil.copyfile(HERE / "config.php", cfg / "config.php")
        (cfg / "security.php").write_text("<?php return ['encryptionnonce'=>'" + secrets.token_hex(24)
                                         + "','encryptionsecretboxkey'=>'" + secrets.token_hex(32) + "'];")
        env = dict(os.environ, LCC_DSN="mysql:unix_socket=" + sock + ";dbname=campaign_test",
                   YII_CONSOLE_COMMANDS=str(HERE), LCC_STAFF_PASSWORD=secrets.token_urlsafe(20),
                   LCC_LOGIN="testadmin", LCC_PASSWORD=secrets.token_urlsafe(20),
                   LCC_ARCHIVE=str(plugin.resolve()), LCC_TREE=str(tree), LCC_PHP=php)
        if upgrade_from:
            env["LCC_UPGRADE_FROM"] = str(upgrade_from.resolve())
        if elections:
            env["LCC_ELECTIONS_ZIP"] = str(elections.resolve())
        subprocess.run([php, "-d", "memory_limit=768M", "application/commands/console.php", "install",
                        env["LCC_LOGIN"], env["LCC_PASSWORD"], "Synthetic Admin", "test@example.invalid", "verbose"],
                       cwd=tree, env=env, stdout=subprocess.DEVNULL, check=True)
        with socket.socket() as test_socket:
            test_socket.bind(("127.0.0.1", 0))
            port = test_socket.getsockname()[1]
        host = "127.0.0.1:" + str(port)
        base = "http://" + host
        with running([php, "-d", "memory_limit=768M", "-d", "upload_max_filesize=64M", "-d", "post_max_size=66M",
                      "-d", "opcache.revalidate_freq=0", "-d", "opcache.file_update_protection=0",
                      "-S", host, "-t", str(tree)], work / "php.log", env=env, cwd=tree) as webproc:
            retry(lambda: urllib.request.urlopen(base + "/index.php/admin", timeout=8).close() is None, webproc)
            env["LCC_BASE"] = base
            subprocess.run(["node", str(HERE / "planner.cjs")], env=env, check=True)
    print("PASS native integration on LimeSurvey CE " + version)

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="Original supported CE 6.17.19 or 7.11.0 archive")
    parser.add_argument("--php", default="php")
    parser.add_argument("--plugin", type=Path, default=HERE.parents[1] / "dist/LimeControlCampaigns-0.3.0.zip")
    parser.add_argument("--elections", type=Path, help="Optional Elections ZIP to test co-installation")
    parser.add_argument("--upgrade-from", type=Path, help="Install an earlier package first and upgrade with existing campaign data")
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="lcc-") as tmp:
        run(args.archive, args.php, Path(tmp), args.plugin, args.elections, args.upgrade_from)
