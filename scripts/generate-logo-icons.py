from pathlib import Path
from PIL import Image, ImageDraw

OUT = Path(__file__).parents[1] / "public" / "brand"

def icon(size: int, maskable: bool = False) -> Image.Image:
    image = Image.new("RGBA", (size, size), "#173d2e" if maskable else (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    pad = size * (0.08 if maskable else 0.03)
    draw.rounded_rectangle((pad, pad, size - pad, size - pad), radius=size * .22, fill="#245c45", outline="#102d22", width=max(2, size // 32))
    center = size / 2
    points = []
    for index in range(16):
        angle = -3.14159 / 2 + index * 3.14159 / 8
        radius = size * (.36 if index % 2 == 0 else .13)
        points.append((center + radius * __import__("math").cos(angle), center + radius * __import__("math").sin(angle)))
    draw.polygon(points, fill="#d5a448")
    draw.text((center, center), "S", fill="#fffdf8", anchor="mm", font=None)
    return image

for filename, size, maskable in [
    ("icon-192.png", 192, False),
    ("icon-512.png", 512, False),
    ("icon-512-maskable.png", 512, True),
    ("apple-touch-icon.png", 180, False),
]:
    icon(size, maskable).save(OUT / filename)
