"""Exercise the REST publisher against the isolated browser fixture."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
from urllib.parse import urlsplit
from urllib.request import urlopen


def main():
    if urlsplit(os.environ.get("WP_URL", "")).hostname not in ("127.0.0.1", "localhost"):
        raise ValueError("Markdown smoke test requires an isolated loopback site.")
    root = Path(__file__).resolve().parents[1]
    with tempfile.TemporaryDirectory() as work:
        source = Path(work) / "fixture.md"
        metadata = {
            "id": f"test-reading-{time.time_ns()}",
            "title": "隔离发布测试",
            "categories": ["writing"],
            "tags": ["test-reading"],
        }
        source.write_text(
            "---\n" + json.dumps(metadata, ensure_ascii=False) + "\n---\n"
            "一篇 **Markdown** 合成草稿。\n\n| 列 | 内容 |\n| -- | -- |\n| 一 | 文字 |\n",
            encoding="utf-8",
        )
        command = [sys.executable, str(root / "scripts/publish_markdown.py"), str(source)]
        first = json.loads(subprocess.check_output(command))
        repeat = json.loads(subprocess.check_output(command))
        published = json.loads(subprocess.check_output([*command, "--publish"]))
        assert first["id"] == repeat["id"] == published["id"]
        assert first["status"] == repeat["status"] == "draft"
        assert published["status"] == "publish"
        rejected = subprocess.run(command, capture_output=True, text=True)
        assert rejected.returncode == 1 and "publish" in rejected.stderr
        with urlopen(published["link"], timeout=10) as response:
            html = response.read().decode()
        assert "<strong>Markdown</strong>" in html and "<table>" in html
        result = {
            "first": first, "repeat": repeat, "explicit_publish": published,
            "default_after_publish_refuses_change": True, "public_html_contains_table_and_emphasis": True,
        }
        evidence = json.dumps(result, ensure_ascii=False, indent=2)
        (root / "dist" / "markdown-results.json").write_text(evidence + "\n", encoding="utf-8")
        print(evidence)


if __name__ == "__main__":
    main()
