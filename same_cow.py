"""
same_cow.py - finds out if a cow was already registered, by its photos. Used by app_cow.py.

same:  the same picture was sent before (also after it was made smaller or saved again).
alike: another picture, but the coat of that side has the same details in the same places.
"""
import os

import cv2
import numpy as np

from coat import cow_mask

PHOTOS = os.path.join(os.path.dirname(os.path.abspath(__file__)), "uploads", "cows")
SAME = 24        # of 256 points. Measured: a photo sent again 3-5, different cows 106 and more
ALIKE = 18       # details of the coat that agree in position. Measured: different cows at most 6
_prints = {}
_details = {}


def _small(image, longest):
    k = longest / max(image.shape[:2])
    return cv2.resize(image, None, fx=k, fy=k, interpolation=cv2.INTER_AREA) if k < 1 else image


def _open(name):
    path = os.path.join(PHOTOS, os.path.basename(name))
    data = np.fromfile(path, np.uint8) if os.path.isfile(path) else None
    return cv2.imdecode(data, cv2.IMREAD_COLOR) if data is not None and data.size else None


def _print(image):
    grey = cv2.resize(cv2.cvtColor(image, cv2.COLOR_BGR2GRAY), (17, 16), interpolation=cv2.INTER_AREA).astype(int)
    return (grey[:, 1:] > grey[:, :-1]).ravel()


def _detail(model, image):
    """Points of the coat, only inside the cow, so the same field or wall does not count"""
    image = _small(image, 900)
    mask = cow_mask(model, image)
    if mask is None:
        return None
    mask = cv2.erode(mask, np.ones((3, 3), np.uint8), iterations=6)
    points, words = cv2.SIFT_create(1200).detectAndCompute(cv2.cvtColor(image, cv2.COLOR_BGR2GRAY), mask * 255)
    if words is None or len(points) < 12:
        return None
    words = np.sqrt(words / (words.sum(axis=1, keepdims=True) + 1e-7)).astype(np.float32)
    return np.float32([p.pt for p in points]), words


def _agree(a, b):
    """How many details agree in position"""
    if a is None or b is None:
        return 0
    pairs = cv2.BFMatcher(cv2.NORM_L2).knnMatch(a[1], b[1], k=2)
    good = [p[0] for p in pairs if len(p) == 2 and p[0].distance < 0.75 * p[1].distance]
    if len(good) < 12:
        return 0
    _, inside = cv2.findHomography(a[0][[m.queryIdx for m in good]], b[0][[m.trainIdx for m in good]], cv2.RANSAC, 8.0)
    return int(inside.sum()) if inside is not None else 0


def _of_file(store, name, make):
    if name not in store:
        image = _open(name)
        store[name] = make(image) if image is not None else None
    return store[name]


def compare(model, photos, cows, deep):
    """
    photos: {view: picture}, cows: {number: {view: file name}}
    Answer: {number: {'same': [views], 'alike': [views]}}, only cows that match
    """
    mine = {view: _print(image) for view, image in photos.items()}
    coats = {v: _detail(model, photos[v]) for v in ("left", "right") if v in photos} if deep else {}
    found = {}
    for number, files in cows.items():
        theirs = [p for f in files.values() if (p := _of_file(_prints, f, _print)) is not None]
        same = [v for v, p in mine.items() if any((p != t).sum() <= SAME for t in theirs)]
        alike = [v for v, c in coats.items() if v not in same and v in files and _agree(c, _of_file(_details, files[v], lambda i: _detail(model, i))) >= ALIKE]
        if same or alike:
            found[number] = {"same": same, "alike": alike}
    return found
