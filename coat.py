"""
coat.py - finds the coat patches of a cow in a side photo and places them on the Form 53 drawing.
Used by app_cow.py. The drawing is 800 x 573 (see mobile-app/src/data/cowDrawing.js), the right side.
"""
import os

import cv2
import numpy as np

from cow_marks import find_brands, find_face_mark, WIDE

W, H = 800, 573
COW = 19                 # "cow" in the YOLO segmentation model
SMALLEST = 0.012         # patches below 1.2% of the side are left out
MOST = 14
FOREHEAD = (645, 82)     # on the right drawing
HERE = os.path.dirname(os.path.abspath(__file__))
BODY = cv2.imread(os.path.join(HERE, "assets", "cow-body.png"), cv2.IMREAD_GRAYSCALE).reshape(H, W)


def cow_mask(model, image):
    """The whole cow, cut out of the photo. None when no cow is found."""
    found = model(image, classes=[COW], retina_masks=True, verbose=False)[0]
    if found.masks is None or not len(found.masks):
        return None
    masks = found.masks.data.cpu().numpy() > 0.5
    best = max(masks, key=lambda m: m.sum()).astype(np.uint8)
    if best.shape != image.shape[:2]:
        best = cv2.resize(best, (image.shape[1], image.shape[0]), interpolation=cv2.INTER_NEAREST)
    return best if best.mean() > 0.03 else None


def on_drawing(image, mask, side):
    """The photo stretched over the drawing. Places the photo cannot fill take the nearest coat colour."""
    ys, xs = np.nonzero(mask)
    x1, x2, y1, y2 = xs.min(), xs.max() + 1, ys.min(), ys.max() + 1
    cut, inside = image[y1:y2, x1:x2], mask[y1:y2, x1:x2]
    inside = cv2.erode(inside, np.ones((3, 3), np.uint8), iterations=max(1, (x2 - x1) // 200))
    _, near = cv2.distanceTransformWithLabels(1 - inside, cv2.DIST_L2, 5, labelType=cv2.DIST_LABEL_PIXEL)
    place = np.zeros(near.max() + 1, dtype=np.int64)
    place[near[inside > 0]] = np.flatnonzero(inside)
    cut = cut.reshape(-1, 3)[place[near]]

    by, bx = np.nonzero(BODY)
    full = np.zeros((H, W, 3), np.uint8)
    # A left photo shows the head on the left. The left drawing is mirrored too, so nothing is turned around.
    left, right = (bx.min(), bx.max()) if side == "Right" else (W - 1 - bx.max(), W - 1 - bx.min())
    top, bottom = by.min(), by.max()
    full[top:bottom + 1, left:right + 1] = cv2.resize(cut, (right - left + 1, bottom - top + 1), interpolation=cv2.INTER_AREA)
    return full


def colour_name(lab):
    """Plain name of a coat colour. lab: OpenCV Lab, 0-255."""
    light, a, b = lab[0] / 2.55, lab[1] - 128, lab[2] - 128
    if np.hypot(a, b) < 11:
        return "Black" if light < 30 else "Dark grey" if light < 48 else "Grey" if light < 56 else "Light grey" if light < 70 else "White"
    if light < 24:
        return "Black"
    if light < 42:
        return "Dark brown"
    if a > 13 and light < 62:
        return "Reddish brown"
    if light < 62:
        return "Brown"
    return "Light brown" if light < 74 else "Cream"


def is_other_colour(lab, base):
    """A shadow has the same colour, only darker. A patch differs clearly."""
    light = abs(lab[0] - base[0]) / 2.55
    tint = np.hypot(lab[1] - base[1], lab[2] - base[2])
    return light > 30 or (tint > 14 and light > 8)


def hex_of(lab):
    b, g, r = cv2.cvtColor(np.uint8([[lab]]), cv2.COLOR_LAB2BGR)[0, 0]
    return "#%02x%02x%02x" % (r, g, b)


def area_name(x, y, side):
    """Same body parts as bodyPart() in the app"""
    x, y = (x if side == "Right" else W - x) / W, y / H
    if y > 0.62 and 0.22 < x < 0.52 and y < 0.7:
        return "belly"
    if y > 0.62:
        return "hind leg" if x < 0.3 else "front leg"
    if x > 0.72:
        return "head"
    if x > 0.68:
        return "neck"
    if x < 0.28:
        return "rump and hip" if y < 0.35 else "thigh"
    if x > 0.48:
        return "top of the shoulder" if y < 0.2 else "shoulder"
    return "back" if y < 0.22 else "belly" if y > 0.5 else "side of the body"


def path_of(contours, exact=1.6):
    parts = []
    for c in contours:
        c = cv2.approxPolyDP(c, exact, True).reshape(-1, 2)
        if len(c) > 2:
            parts.append("M" + "L".join(f"{x} {y}" for x, y in c) + "Z")
    return "".join(parts)


def brands_on_drawing(image, mask, side):
    """The lines of each brand, at the same place on the drawing as on the cow"""
    by, bx = np.nonzero(BODY)
    left, right = (bx.min(), bx.max()) if side == "Right" else (W - 1 - bx.max(), W - 1 - bx.min())
    marks = []
    for b in find_brands(image, mask, side):
        shape = cv2.resize(cv2.dilate(b["shape"], np.ones((3, 3), np.uint8)) * 255, (right - left + 1, by.max() - by.min() + 1), interpolation=cv2.INTER_AREA)
        lines, _ = cv2.findContours((shape > 110).astype(np.uint8), cv2.RETR_CCOMP, cv2.CHAIN_APPROX_SIMPLE)
        lines = [c + np.array([[left, by.min()]]) for c in lines]
        area = area_name(left + b["x"] * (right - left), by.min() + b["y"] * (by.max() - by.min()), side)
        marks.append({"id": f"{side[0]}M{len(marks) + 1}", "name": "Brand", "area": area, "color": "#7a1020", "d": path_of(lines, 0.7)})
    return marks


def find_face(model, image):
    """The white mark on the forehead of a front photo, for both drawings. The drawing shows the face from the front."""
    image = smaller(image)
    mask = cow_mask(model, image)
    shape = None if mask is None else find_face_mark(image, mask)
    if shape is None:
        return None
    k = min(300 / WIDE, 70 / shape.shape[1], 60 / shape.shape[0])
    shape = cv2.resize(shape * 255, None, fx=k, fy=k, interpolation=cv2.INTER_AREA)
    lines, _ = cv2.findContours((shape > 110).astype(np.uint8), cv2.RETR_CCOMP, cv2.CHAIN_APPROX_SIMPLE)
    at = lambda x: path_of([c + np.array([[x - shape.shape[1] // 2, FOREHEAD[1] - shape.shape[0] // 2]]) for c in lines], 0.7)
    d = at(FOREHEAD[0])
    return {"patches": [], "marks": [{"id": "F1", "name": "White mark", "area": "forehead", "color": "#ffffff", "d": d, "left": at(W - FOREHEAD[0])}]} if d else None


def smaller(image):
    long = max(image.shape[:2])
    return cv2.resize(image, None, fx=1280 / long, fy=1280 / long, interpolation=cv2.INTER_AREA) if long > 1280 else image


def find_patches(model, image, side):
    """{'base', 'name', 'patches': [{id, name, area, percent, color, d}], 'marks': brands} or None when there is no cow"""
    image = smaller(image)
    mask = cow_mask(model, image)
    if mask is None:
        return None
    body = BODY if side == "Right" else cv2.flip(BODY, 1)
    picture = cv2.bilateralFilter(on_drawing(image, mask, side), 9, 45, 9)
    lab = cv2.cvtColor(picture, cv2.COLOR_BGR2LAB)
    pixels = lab[body > 0].astype(np.float32)

    cv2.setRNGSeed(7)  # the same photo always gives the same patches
    rule = (cv2.TERM_CRITERIA_EPS + cv2.TERM_CRITERIA_MAX_ITER, 40, 0.5)
    _, labels, centres = cv2.kmeans(pixels, 4, None, rule, 3, cv2.KMEANS_PP_CENTERS)
    # Shades of one colour become one group again
    sizes = np.bincount(labels.ravel(), minlength=4)
    groups = []
    for i in np.argsort(-sizes):
        for g in groups:
            if not is_other_colour(centres[i], centres[g[0]]):
                g.append(i)
                break
        else:
            groups.append([i])
    groups.sort(key=lambda g: -sizes[g].sum())
    colour = lambda g: np.average(centres[g], axis=0, weights=sizes[g])
    base = colour(groups[0])
    result = {"base": hex_of(base), "name": colour_name(base), "patches": [], "marks": brands_on_drawing(image, mask, side)}

    which = np.full((H, W), 255, np.uint8)
    which[body > 0] = labels.ravel()
    total = int((body > 0).sum())
    for g in groups[1:]:
        area = np.isin(which, g).astype(np.uint8)
        area = cv2.morphologyEx(area, cv2.MORPH_OPEN, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (7, 7)))
        area = cv2.morphologyEx(area, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (9, 9))) & (body > 0).astype(np.uint8)
        count, parts, stats, middle = cv2.connectedComponentsWithStats(area)
        for n in range(1, count):
            share = stats[n, cv2.CC_STAT_AREA] / total
            if share < SMALLEST:
                continue
            one = (parts == n).astype(np.uint8)
            outer, _ = cv2.findContours(one, cv2.RETR_CCOMP, cv2.CHAIN_APPROX_SIMPLE)
            tone = np.median(lab[one > 0], axis=0)
            place = area_name(*middle[n], side)
            from_tail = middle[n][0] if side == "Right" else W - middle[n][0]
            if from_tail < 0.08 * W and stats[n, cv2.CC_STAT_HEIGHT] > 2.5 * stats[n, cv2.CC_STAT_WIDTH]:
                place = "tail"
            if place == "belly" and share < 0.04 and 0 < (base[0] - tone[0]) / 2.55 < 45:
                continue  # the shadow under the cow
            result["patches"].append({"name": colour_name(tone), "area": place, "percent": round(share * 100, 1),
                                      "color": hex_of(tone), "d": path_of(outer)})
    result["patches"].sort(key=lambda p: -p["percent"])
    result["patches"] = result["patches"][:MOST]
    for n, p in enumerate(result["patches"]):
        p["id"] = f"{side[0]}{n + 1}"
    return result
