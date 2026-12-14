"""Build the isolated WordPress Playground fixture."""
import base64
import json
import math
import os
from pathlib import Path
import random
import sys

from PIL import Image, ImageDraw, ImageFilter

out = Path(sys.argv[1]).resolve()
out.mkdir(parents=True, exist_ok=True)
password = base64.b64encode(os.environ["TEST_WP_ADMIN_PASSWORD"].encode()).decode("ascii")
steps = [
    {"step": "defineWpConfigConsts", "consts": {
        "WP_ENVIRONMENT_TYPE": "local", "WP_DEBUG": True, "WP_DEBUG_DISPLAY": False,
    }},
    {"step": "writeFile", "path": "/wordpress/wp-content/mu-plugins/nb2046-test.php",
     "data": "<?php require __DIR__ . '/nb2046-test/fixture.php';"},
    {"step": "runPHP", "code": "<?php require '/wordpress/wp-load.php'; "
     "$admin=get_user_by('login','admin'); wp_set_password(base64_decode('" + password + "'), $admin->ID);"},
]
(out / "blueprint.json").write_text(json.dumps({"steps": steps}), encoding="utf-8")

random.seed(2046)
width, height = 1120, 630
image = Image.new("RGB", (width, height))
draw = ImageDraw.Draw(image)
for y in range(height):
    if y < 330:
        position = y / 330
        start, end = (130, 150, 155), (225, 204, 173)
    else:
        position = (y - 330) / (height - 330)
        start, end = (130, 139, 133), (69, 93, 91)
    color = tuple(int(a + (b - a) * position) for a, b in zip(start, end))
    draw.line((0, y, width, y), fill=color)
for layer, (base, amplitude, color) in enumerate([
    (330, 57, (118, 131, 129)), (342, 43, (91, 112, 110)), (366, 33, (65, 92, 90)),
]):
    points = []
    for x in range(0, width + 5, 4):
        broad_wave = abs(math.sin(x / (85 + 23 * layer) + layer)) * amplitude
        fine_wave = abs(math.sin(x / 39 + layer)) * 13
        points.append((x, base - broad_wave - fine_wave))
    draw.polygon(points + [(width, base + 7), (0, base + 7)], fill=color)
for _ in range(2400):
    y = random.randrange(373, height)
    x = random.randrange(width)
    length = random.randrange(6, 130)
    shade = random.choice([(148, 151, 135), (106, 127, 121), (84, 110, 110), (160, 158, 135)])
    draw.line((x, y, x + length, y), fill=shade)
image = image.filter(ImageFilter.GaussianBlur(1.05))
image.save(out / "shore.jpg", quality=90)
image.rotate(90, expand=True).resize((720, 1280)).save(out / "portrait.jpg", quality=90)
image.resize((94, 53)).save(out / "small.jpg", quality=90)
image.resize((2400, 1350)).save(out / "wide.jpg", quality=90)
