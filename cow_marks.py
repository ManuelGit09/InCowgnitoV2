"""
cow_marks.py - finds brands on the body and white marks on the forehead of a cow.
Used by coat.py (certificate drawing) and cow_engine.py (description). Photos are OpenCV images (blue-green-red).
A brand is a thin, compact line like a letter, on a coat of one colour, with sharp edges. On a coat with many
patches of the same tone it cannot be told from the pattern, so nothing is reported there.
"""
import cv2
import numpy as np

WIDE = 900  # the cow is scaled to this width first


def _round(n):
    return cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (n, n))


def _light(image):
    return cv2.GaussianBlur(cv2.cvtColor(image, cv2.COLOR_BGR2LAB)[..., 0], (0, 0), 1.3)


def _cut(image, mask):
    """Only the cow, WIDE pixels wide"""
    ys, xs = np.nonzero(mask)
    part = np.s_[ys.min():ys.max() + 1, xs.min():xs.max() + 1]
    k = WIDE / (xs.max() + 1 - xs.min())
    image = cv2.resize(image[part], None, fx=k, fy=k, interpolation=cv2.INTER_CUBIC if k > 1 else cv2.INTER_AREA)
    return image, cv2.resize(mask[part], (image.shape[1], image.shape[0]), interpolation=cv2.INTER_NEAREST)


def _body(mask, side):
    """Trunk and thighs, without head, tail, legs and the outline"""
    h, w = mask.shape
    pad = cv2.copyMakeBorder(mask, 70, 70, 70, 70, cv2.BORDER_CONSTANT)
    body = cv2.erode(cv2.morphologyEx(pad, cv2.MORPH_OPEN, _round(131)), _round(29))[70:-70, 70:-70]
    from_tail = np.arange(w) / w if side == "Right" else 1 - np.arange(w) / w
    body = body * (from_tail < 0.68)[None].astype(np.uint8)
    body[int(0.66 * h):] = 0
    return body


def _is_brand(s):
    long, short = max(s["w"], s["h"]), min(s["w"], s["h"])
    clear = s["contrast"] >= 22 and s["rough"] <= 0.55 * s["contrast"] and s["edge"] >= 2.2 * s["around"]
    faint = s["contrast"] >= 17 and s["rough"] <= 0.65 * s["contrast"] and s["edge"] >= 2.5 * s["around"] and s["edge"] >= 60
    return (26 <= long <= 230 and short >= 20 and long / short < 3.6 and s["thick"] <= 17 and s["turn"] >= 1.7
            and s["rough"] <= 22 and (clear or faint))


def _strokes(light, mask, body):
    """Groups of thin lines that are darker than the coat around them"""
    hat = cv2.morphologyEx(light, cv2.MORPH_BLACKHAT, _round(19)).astype(np.float32)
    ink = ((hat > 16) & (body > 0)).astype(np.uint8)
    n, label, stats, _ = cv2.connectedComponentsWithStats(ink, connectivity=8)
    strong = np.bincount(label.ravel(), weights=(hat > 26).ravel(), minlength=n)
    size = stats[:, cv2.CC_STAT_AREA]
    long = np.maximum(stats[:, cv2.CC_STAT_WIDTH], stats[:, cv2.CC_STAT_HEIGHT])
    keep = (size >= 60) & (strong >= 0.25 * size) & (long >= 14) & (long <= 170)
    keep[0] = False
    ink = keep[label].astype(np.uint8)
    n, label, stats, _ = cv2.connectedComponentsWithStats(cv2.dilate(ink, _round(19)))
    slope = cv2.magnitude(cv2.Sobel(light, cv2.CV_32F, 1, 0), cv2.Sobel(light, cv2.CV_32F, 0, 1))
    for i in range(1, n):
        x, y, w, h = stats[i][:4]
        x0, y0 = max(0, x - 22), max(0, y - 22)
        part = np.s_[y0:y + h + 22, x0:x + w + 22]
        one = (label[part] == i) & (ink[part] > 0)
        ys, xs = np.nonzero(one)
        w, h = int(np.ptp(xs)) + 1, int(np.ptp(ys)) + 1
        if not 26 <= max(w, h) <= 230:
            continue
        shape = one.astype(np.uint8)
        depth = cv2.distanceTransform(cv2.copyMakeBorder(shape, 1, 1, 1, 1, cv2.BORDER_CONSTANT), cv2.DIST_L2, 3)
        thick = 2 * float(np.percentile(depth[depth > 0], 90))
        near = cv2.dilate(shape, _round(9)) > 0
        far = (cv2.dilate(shape, _round(41)) > 0) & ~near & (mask[part] > 0)
        if not far.any():
            continue
        inside, around = float(np.median(light[part][one])), float(np.median(light[part][far]))
        yield {"w": w, "h": h, "x": x0 + int(xs.min()) + w / 2, "y": y0 + int(ys.min()) + h / 2,
               "thick": thick, "turn": len(xs) / max(1.5, thick * 0.8) / max(w, h), "contrast": around - inside,
               "rough": float(np.std(light[part][far])), "edge": float(np.percentile(slope[part][near], 75)),
               "around": float(np.percentile(slope[part][far], 80)),
               "part": part, "shape": shape}


def find_brands(image, mask, side):
    """[{x, y: middle from 0 to 1, tone, shape: mask of the lines on the cut-out cow}], the clearest first"""
    image, mask = _cut(image, mask)
    body = _body(mask, side)
    if (body > 0).sum() < 5000:
        return []
    light, found = _light(image), []
    coat = light[body > 0].astype(np.float32)
    if (np.abs(coat - np.median(coat)) > 70).mean() > 0.12:
        return []  # black and white, for example
    h, w = mask.shape
    for tone in ("dark", "light"):
        for s in _strokes(light if tone == "dark" else 255 - light, mask, body):
            from_tail = s["x"] / w if side == "Right" else 1 - s["x"] / w
            udder = from_tail < 0.45 and s["y"] / h > 0.52
            if udder or not _is_brand(s):
                continue
            shape = np.zeros((h, w), np.uint8)
            shape[s["part"]] = s["shape"]
            found.append({"x": s["x"] / w, "y": s["y"] / h, "tone": tone, "contrast": s["contrast"], "shape": shape})
    return sorted(found, key=lambda s: -s["contrast"])[:6]


def find_face_mark(image, mask):
    """White mark on the forehead in a front photo: its shape as a small mask, or None"""
    image, mask = _cut(image, mask)
    w = mask.shape[1]
    lab, light = cv2.cvtColor(image, cv2.COLOR_BGR2LAB), _light(image)
    area = np.zeros_like(mask)
    area[int(0.04 * w):int(0.33 * w), int(0.36 * w):int(0.64 * w)] = 1  # above the eyes
    area &= cv2.erode(mask, _round(25))
    if not area.any():
        return None
    hat = cv2.morphologyEx(light, cv2.MORPH_TOPHAT, _round(61))
    spots = ((hat > 16) & (area > 0) & (light > max(165, float(np.median(light[area > 0])) + 24))).astype(np.uint8)
    spots = cv2.morphologyEx(cv2.morphologyEx(spots, cv2.MORPH_OPEN, _round(5)), cv2.MORPH_CLOSE, _round(9))
    n, label, stats, _ = cv2.connectedComponentsWithStats(spots)
    for i in sorted(range(1, n), key=lambda i: -stats[i][cv2.CC_STAT_AREA]):
        x, y, bw, bh, size = stats[i]
        one = (label == i).astype(np.uint8)
        ring = (cv2.dilate(one, _round(41)) > 0) & ~(cv2.dilate(one, _round(9)) > 0) & (mask > 0)
        if size < 700 or min(bw, bh) < 14 or not ring.any():
            continue
        contrast = float(np.median(light[one > 0])) - float(np.median(light[ring]))
        tint = float(np.hypot(*(np.median(lab[one > 0][:, 1:], axis=0) - 128)))
        # The coat around a mark is even. An ear, a muzzle or a white face with dark sides is not a mark.
        if contrast >= 20 and tint < 14 and float(np.std(light[ring])) <= 20:
            return one[y:y + bh, x:x + bw]
    return None
