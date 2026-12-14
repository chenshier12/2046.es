#!/usr/bin/env python3
"""Upload Markdown as WordPress posts through the REST API."""
import argparse
import base64
import json
import os
from pathlib import Path
import re
import sys
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener

from markdown_it import MarkdownIt


class PublishingError(Exception):
    pass


class RefuseRedirects(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class WordPress:
    def __init__(self):
        try:
            url = os.environ["WP_URL"].rstrip("/")
            username = os.environ["WP_USERNAME"]
            password = os.environ["WP_APP_PASSWORD"]
        except KeyError as error:
            raise PublishingError(f"缺少环境变量 {error.args[0]}") from None
        parsed = urlsplit(url)
        loopback = parsed.hostname in {"localhost", "127.0.0.1", "::1"}
        if (
            parsed.scheme != "https" and not (loopback and parsed.scheme == "http")
            or not parsed.hostname or parsed.query or parsed.fragment or parsed.username or parsed.password
        ):
            raise PublishingError("WP_URL 必须为有效的 HTTPS 站点地址。HTTP 仅用于本机测试。")
        self.base = url
        self.authorization = "Basic " + base64.b64encode(f"{username}:{password}".encode()).decode()
        self.opener = build_opener(RefuseRedirects())

    def request(self, route, query=None, data=None):
        params = {"rest_route": "/wp/v2/" + route, **(query or {})}
        payload = None if data is None else json.dumps(data).encode()
        request = Request(self.base + "/?" + urlencode(params, doseq=True), data=payload, headers={
            "Authorization": self.authorization,
            "Content-Type": "application/json",
            "Accept": "application/json",
        })
        try:
            with self.opener.open(request, timeout=30) as response:
                return json.load(response)
        except HTTPError as error:
            raise PublishingError(f"WordPress REST API 返回 HTTP {error.code}") from None
        except (URLError, OSError, ValueError):
            raise PublishingError("WordPress REST API 请求失败或结果不是有效 JSON") from None

    def term_ids(self, route, slugs):
        ids = []
        for slug in slugs:
            matches = self.request(route, {"slug": slug, "per_page": 2})
            if len(matches) != 1 or matches[0]["slug"] != slug:
                raise PublishingError(f"找不到唯一的 {route} 词条 {slug}")
            ids.append(matches[0]["id"])
        return ids

    def save(self, data, publish):
        slug = data["slug"]
        existing = self.request("posts", {
            "slug": slug, "context": "edit", "per_page": 2, "status": "publish,draft,pending,private,future,trash",
        })
        if len(existing) > 1:
            raise PublishingError(f"{slug} 已有多篇匹配文章")
        status = "publish" if publish else "draft"
        if existing and existing[0]["status"] != "draft" and not (publish and existing[0]["status"] == "publish"):
            raise PublishingError(f"{slug} 已处于 {existing[0]['status']} 状态，本次操作不修改该文章")
        post_id = existing[0]["id"] if existing else None
        route = f"posts/{post_id}" if post_id else "posts"
        return self.request(route, data={**data, "status": status})


SLUG = re.compile(r"[a-z0-9]+(?:-[a-z0-9]+)*")


def parse(path):
    source = path.read_text(encoding="utf-8")
    if len(source) > 1_000_000:
        raise PublishingError("Markdown 文件超过 100 万字符")
    lines = source.splitlines(keepends=True)
    if not lines or lines[0].strip() != "---":
        raise PublishingError("文件须以 --- 包围的 JSON 元数据开头")
    end = next((index for index, line in enumerate(lines[1:], 1) if line.strip() == "---"), None)
    if end is None:
        raise PublishingError("缺少元数据结束标记")
    metadata = json.loads("".join(lines[1:end]))
    allowed = {"id", "title", "categories", "tags"}
    if not isinstance(metadata, dict) or set(metadata) - allowed:
        raise PublishingError("元数据仅接受 id、title、categories 和 tags")
    key = metadata.get("id")
    title = metadata.get("title", "")
    if not isinstance(key, str) or len(key) > 100 or not SLUG.fullmatch(key) or not isinstance(title, str):
        raise PublishingError("id 须为小写 ASCII slug，title 须为字符串")
    for field in ("categories", "tags"):
        values = metadata.get(field, [])
        if not isinstance(values, list) or not all(isinstance(item, str) and item for item in values):
            raise PublishingError(f"{field} 须为已有 WordPress slug 的字符串数组")
    content = MarkdownIt("commonmark", {"html": False}).enable("table").render("".join(lines[end + 1:]))
    if not content.strip():
        raise PublishingError("缺少正文")
    return metadata, {"slug": "nb2046-" + key, "title": title, "content": content}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("files", nargs="+", type=Path)
    parser.add_argument("--publish", action="store_true", help="明确授权发布文章")
    args = parser.parse_args()
    try:
        wordpress = WordPress()
    except PublishingError as error:
        print(error, file=sys.stderr)
        return 1
    failed = False
    seen = set()
    for path in args.files:
        try:
            metadata, data = parse(path)
            if data["slug"] in seen:
                raise PublishingError("同一批次中 id 重复")
            seen.add(data["slug"])
            for field in ("categories", "tags"):
                if field in metadata:
                    data[field] = wordpress.term_ids(field, metadata[field])
            result = wordpress.save(data, args.publish)
            print(json.dumps({"file": str(path), "id": result["id"], "status": result["status"], "link": result["link"]}, ensure_ascii=False))
        except (PublishingError, OSError, ValueError, KeyError) as error:
            failed = True
            print(f"{path}: {error}", file=sys.stderr)
    return int(failed)


if __name__ == "__main__":
    sys.exit(main())
