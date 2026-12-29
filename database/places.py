"""
Makes the address lists and map outlines in mobile-app/public/places. Only needed when barangays change.
Download geojson-medres.zip from https://github.com/faeldon/philippines-json-maps/releases (MIT; boundaries CC BY-IGO: NAMRIA and PSA, through OCHA), then run:
    python database/places.py geojson-medres.zip

index.json       [[province code, name, [[municipality code, name], ...]], ...]
<province>.json  { municipality code: [[barangay code, name, longitude, latitude], ...] }
map/<code>.json  { "box": [west, south, east, north], "shapes": { code: path } }  The path counts in steps of 0.0002 degrees from west and north.
                 One map for each province (its municipalities). <province>-towns.json has a map of the barangays for each municipality, for Batangas only.
"""
import json, math, re, sys, zipfile
from pathlib import Path

OUT = Path(__file__).resolve().parent.parent / "mobile-app" / "public" / "places"
STEP = 0.0002
DETAILED = {401000000}  # Batangas
files = zipfile.ZipFile(sys.argv[1])
names = files.namelist()
METRO = "1300000000"  # The four districts of Metro Manila are one entry, because people do not know their district.
load = lambda name: [f for f in json.loads(files.read(name))["features"]]
code = lambda number: f"{number:010d}"
clean = lambda name: re.sub(r"\s+", " ", re.sub(r"\s*\(Not a Province\)", "", name)).strip()


def province_of(number):
    return METRO if code(number).startswith("13") else code(number)


def town_name(name):
    """People look for Lipa City, not City of Lipa"""
    name = clean(name)
    return f"{name[8:]} City" if name.startswith("City of ") and name != "City of Manila" else name


def polygons(shape):
    return [shape["coordinates"]] if shape["type"] == "Polygon" else shape["coordinates"]


def center(shape):
    """The middle of the largest part, moved inside it when the shape is bent"""
    def area(ring):
        return sum(a[0] * b[1] - b[0] * a[1] for a, b in zip(ring, ring[1:])) / 2
    ring = max((p[0] for p in polygons(shape)), key=lambda r: abs(area(r)))
    # Counted from the first point, because these numbers are very small.
    ox, oy = ring[0]
    r = [(x - ox, y - oy) for x, y in ring]
    size = area(r)
    if size:
        x = sum((a[0] + b[0]) * (a[0] * b[1] - b[0] * a[1]) for a, b in zip(r, r[1:])) / 6 / size
        y = sum((a[1] + b[1]) * (a[0] * b[1] - b[0] * a[1]) for a, b in zip(r, r[1:])) / 6 / size
    else:
        x, y = r[0]
    cuts = sorted(a[0] + (y - a[1]) * (b[0] - a[0]) / (b[1] - a[1]) for a, b in zip(r, r[1:]) if (a[1] > y) != (b[1] > y))
    inside = [(cuts[i], cuts[i + 1]) for i in range(0, len(cuts) - 1, 2)]
    if inside and not any(a < x < b for a, b in inside):
        a, b = max(inside, key=lambda c: c[1] - c[0])
        x = (a + b) / 2
    return round(ox + x, 5), round(oy + y, 5)


def map_of(features, key):
    points = [p for f in features for poly in polygons(f["geometry"]) for p in poly[0]]
    west, south, east, north = min(p[0] for p in points), min(p[1] for p in points), max(p[0] for p in points), max(p[1] for p in points)
    shapes = {}
    for f in features:
        path = ""
        for poly in polygons(f["geometry"]):
            for ring in poly:
                steps = [(round((x - west) / STEP), round((north - y) / STEP)) for x, y in ring[:-1]]
                steps = [p for i, p in enumerate(steps) if i == 0 or p != steps[i - 1]]
                if len(steps) < 3:
                    continue
                path += f"M{steps[0][0]} {steps[0][1]}l" + " ".join(f"{b[0] - a[0]} {b[1] - a[1]}" for a, b in zip(steps, steps[1:])) + "z"
        shapes[code(f["properties"][key])] = path
    return {"box": [round(v, 5) for v in (west, south, east, north)], "shapes": shapes}


def write(name, data):
    path = OUT / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, ensure_ascii=False, separators=(",", ":")), "utf-8")


index, lists, total = [], {}, 0
detailed = {}
owner = {}  # municipality: province
for name in names:
    if "/provdists-region-" in name:
        for f in load(name):
            province = province_of(f["properties"]["adm2_psgc"])
            if not any(p[0] == province for p in index):
                index.append([province, "Metro Manila" if province == METRO else clean(f["properties"]["adm2_en"]), []])
index.sort(key=lambda p: p[1])
parts = {}  # province: its municipalities
for name in names:
    if "/municities-provdist-" in name:
        towns = load(name)
        parts.setdefault(province_of(towns[0]["properties"]["adm2_psgc"]), []).extend(towns)
for province, towns in parts.items():
    next(p for p in index if p[0] == province)[2] = sorted([[code(f["properties"]["adm3_psgc"]), town_name(f["properties"]["adm3_en"])] for f in towns], key=lambda t: t[1])
    owner.update({code(f["properties"]["adm3_psgc"]): province for f in towns})
    write(f"map/{province}.json", map_of(towns, "adm3_psgc"))
for name in names:
    if "/municities/" in name:
        parts = [f for f in load(name) if f["properties"]["geo_level"] != "SubMun"]
        town = code(parts[0]["properties"]["adm3_psgc"])
        lists.setdefault(owner[town], {})[town] = sorted([[code(f["properties"]["adm4_psgc"]), clean(f["properties"]["adm4_en"]), *center(f["geometry"])] for f in parts], key=lambda b: b[1])
        total += len(parts)
        if int(owner[town]) in DETAILED:
            detailed.setdefault(owner[town], {})[town] = map_of(parts, "adm4_psgc")
write("index.json", index)
for province, towns in detailed.items():
    write(f"map/{province}-towns.json", towns)
for province, towns in lists.items():
    write(f"{province}.json", towns)
print(len(index), "provinces,", len(owner), "municipalities and cities,", total, "barangays")
