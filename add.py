import cv2
import numpy as np
import os
from tkinter import Tk, filedialog
from ultralytics import YOLO

# -----------------------------
# STEP 1: File चयन (Explorer)
# -----------------------------
def select_image():
    Tk().withdraw()
    file_path = filedialog.askopenfilename(
        title="Select Cow Image",
        filetypes=[("Image Files", "*.jpg *.jpeg *.png")]
    )
    return file_path

# -----------------------------
# STEP 2: Load Models
# -----------------------------
classifier_model = YOLO("detector.pt")      # Classification model
seg_model = YOLO("yolov8n-seg.pt")          # Segmentation model

# -----------------------------
# STEP 3: Process Image
# -----------------------------
def process_image(image_path):
    img = cv2.imread(image_path)
    original = img.copy()

    # -----------------------------
    # CLASSIFICATION STEP
    # -----------------------------
    cls_results = classifier_model(img)

    probs = cls_results[0].probs
    class_id = int(probs.top1)
    confidence = float(probs.top1conf)

    class_name = cls_results[0].names[class_id]

    print(f"Classification: {class_name} ({confidence:.2f})")

    if class_name.lower() != "cow":
        print("Image is not classified as a cow.")
        return None

    # -----------------------------
    # SEGMENTATION STEP
    # -----------------------------
    seg_results = seg_model(img)

    if seg_results[0].masks is None:
        print("No segmentation mask found.")
        return None

    masks = seg_results[0].masks.data.cpu().numpy()

    # Combine all masks (in case multiple detections)
    combined_mask = np.zeros_like(masks[0], dtype=np.uint8)

    for m in masks:
        combined_mask = np.maximum(combined_mask, m)

    combined_mask = (combined_mask * 255).astype(np.uint8)

    # Resize mask to match image
    combined_mask = cv2.resize(combined_mask, (img.shape[1], img.shape[0]))

    # -----------------------------
    # STEP 4: Find Contours (Outline)
    # -----------------------------
    contours, _ = cv2.findContours(
        combined_mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE
    )

    if len(contours) == 0:
        print("No contours found.")
        return None

    # Get largest contour (main cow)
    largest_contour = max(contours, key=cv2.contourArea)

    # Draw outline
    cv2.drawContours(original, [largest_contour], -1, (0, 255, 0), 2)

    # -----------------------------
    # STEP 5: Bounding Rectangle
    # -----------------------------
    x, y, w, h = cv2.boundingRect(largest_contour)

    return original, (x, y, x + w, y + h)


# -----------------------------
# STEP 6: Show Image (Scaled)
# -----------------------------
def show_image(window_name, image):
    max_width = 1000
    max_height = 700

    h, w = image.shape[:2]
    scale = min(max_width / w, max_height / h)

    resized = cv2.resize(image, (int(w * scale), int(h * scale)))

    cv2.imshow(window_name, resized)
    cv2.waitKey(1)


# -----------------------------
# STEP 7: Crop + Save
# -----------------------------
def crop_and_save(image_path, bbox):
    img = cv2.imread(image_path)
    x1, y1, x2, y2 = bbox

    cropped = img[y1:y2, x1:x2]

    # Resize to standard 224x224
    resized = cv2.resize(cropped, (224, 224))

    # Save in same folder
    folder = os.path.dirname(image_path)
    filename = os.path.basename(image_path)
    name, ext = os.path.splitext(filename)

    save_path = os.path.join(folder, f"{name}_processed{ext}")
    cv2.imwrite(save_path, resized)

    print(f"Saved at: {save_path}")


# -----------------------------
# MAIN FUNCTION
# -----------------------------
def main():
    image_path = select_image()

    if not image_path:
        print("No image selected.")
        return

    result = process_image(image_path)

    if result is None:
        return

    outlined_img, bbox = result

    show_image("Cow Outline Preview", outlined_img)

    while True:
        answer = input("Is the outline correct? (yes/no): ").strip().lower()

        if answer == "yes":
            crop_and_save(image_path, bbox)
            break
        elif answer == "no":
            print("Process canceled.")
            break
        else:
            print("Please type yes or no.")

    cv2.destroyAllWindows()


# -----------------------------
# RUN
# -----------------------------
if __name__ == "__main__":
    main()