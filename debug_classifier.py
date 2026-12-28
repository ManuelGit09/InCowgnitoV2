import sys
import os
import json
from datetime import datetime
from pathlib import Path

import cv2
import torch
from PIL import Image
import numpy as np
from PyQt5.QtWidgets import *
from PyQt5.QtCore import *
from PyQt5.QtGui import *
import threading

# Try to import required ML libraries
try:
    from transformers import BlipProcessor, BlipForConditionalGeneration
    from ultralytics import YOLO
    ML_AVAILABLE = True
except ImportError:
    print("Warning: Some ML libraries not installed.")
    print("pip install torch transformers ultralytics opencv-python pillow pyqt5")
    ML_AVAILABLE = False


class DebugClassifierApp(QMainWindow):
    def __init__(self):
        super().__init__()
        self.model = None
        self.blip_processor = None
        self.blip_model = None
        
        self.init_ui()
        self.load_model()
    
    def init_ui(self):
        self.setWindowTitle("DEBUG - Cow Classifier Test")
        self.setGeometry(50, 50, 1000, 700)
        
        # Simple UI
        central_widget = QWidget()
        layout = QVBoxLayout(central_widget)
        
        # Title
        title = QLabel("🐄 DEBUG - Classifier Testing")
        title.setStyleSheet("font-size: 20pt; font-weight: bold; color: #800000;")
        title.setAlignment(Qt.AlignCenter)
        layout.addWidget(title)
        
        # Status
        self.status_label = QLabel("Loading classification.pt...")
        self.status_label.setStyleSheet("font-size: 12pt;")
        self.status_label.setAlignment(Qt.AlignCenter)
        layout.addWidget(self.status_label)
        
        # Upload button
        self.upload_btn = QPushButton("📷 UPLOAD TEST IMAGE")
        self.upload_btn.clicked.connect(self.upload_image)
        self.upload_btn.setEnabled(False)
        self.upload_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                padding: 15px;
                font-size: 14pt;
                font-weight: bold;
                border-radius: 8px;
            }
            QPushButton:hover {
                background-color: #A00000;
            }
        """)
        layout.addWidget(self.upload_btn)
        
        # Image display
        self.image_label = QLabel()
        self.image_label.setAlignment(Qt.AlignCenter)
        self.image_label.setMinimumHeight(300)
        self.image_label.setStyleSheet("border: 3px solid #800000; background-color: #F8F8F8;")
        self.image_label.setText("Image will appear here")
        layout.addWidget(self.image_label)
        
        # Results panel
        results_group = QGroupBox("DEBUG RESULTS")
        results_group.setStyleSheet("QGroupBox { font-weight: bold; color: #800000; }")
        results_layout = QVBoxLayout()
        
        # Classifier result
        self.classifier_label = QLabel("Classifier: Not run yet")
        self.classifier_label.setStyleSheet("font-size: 14pt; font-weight: bold;")
        results_layout.addWidget(self.classifier_label)
        
        # Raw probabilities
        self.probs_label = QLabel("Probabilities: ")
        self.probs_label.setStyleSheet("font-size: 11pt; font-family: monospace;")
        self.probs_label.setWordWrap(True)
        results_layout.addWidget(self.probs_label)
        
        # BLIP description
        self.blip_label = QLabel("BLIP says: ")
        self.blip_label.setStyleSheet("font-size: 12pt;")
        self.blip_label.setWordWrap(True)
        results_layout.addWidget(self.blip_label)
        
        # Decision
        self.decision_label = QLabel("")
        self.decision_label.setStyleSheet("font-size: 16pt; font-weight: bold; padding: 10px;")
        self.decision_label.setAlignment(Qt.AlignCenter)
        results_layout.addWidget(self.decision_label)
        
        # Model info
        self.model_info = QLabel("")
        self.model_info.setStyleSheet("font-size: 10pt; color: #666666;")
        self.model_info.setWordWrap(True)
        results_layout.addWidget(self.model_info)
        
        results_group.setLayout(results_layout)
        layout.addWidget(results_group)
        
        # Test buttons
        button_layout = QHBoxLayout()
        
        self.test_cow_btn = QPushButton("TEST WITH COW IMAGE")
        self.test_cow_btn.clicked.connect(lambda: self.test_with_sample('cow'))
        self.test_cow_btn.setEnabled(False)
        button_layout.addWidget(self.test_cow_btn)
        
        self.test_cat_btn = QPushButton("TEST WITH CAT IMAGE")
        self.test_cat_btn.clicked.connect(lambda: self.test_with_sample('cat'))
        self.test_cat_btn.setEnabled(False)
        button_layout.addWidget(self.test_cat_btn)
        
        self.test_dog_btn = QPushButton("TEST WITH DOG IMAGE")
        self.test_dog_btn.clicked.connect(lambda: self.test_with_sample('dog'))
        self.test_dog_btn.setEnabled(False)
        button_layout.addWidget(self.test_dog_btn)
        
        layout.addLayout(button_layout)
        
        # Clear button
        self.clear_btn = QPushButton("CLEAR")
        self.clear_btn.clicked.connect(self.clear_results)
        layout.addWidget(self.clear_btn)
        
        self.setCentralWidget(central_widget)
        
        # Status bar
        self.status_bar = QStatusBar()
        self.setStatusBar(self.status_bar)
        self.status_bar.showMessage("Ready")
    
    def load_model(self):
        """Load the classification model"""
        if not ML_AVAILABLE:
            self.status_label.setText("ML libraries not installed")
            return
        
        # Load classification model
        if os.path.exists('classification.pt'):
            try:
                self.status_label.setText("Loading classification.pt...")
                self.model = YOLO('classification.pt')
                
                # Get model info
                class_names = self.model.names
                self.model_info.setText(f"Model loaded. Classes: {class_names}")
                self.status_label.setText(f"✓ Model loaded. Classes: {class_names}")
                
                # Try to load BLIP
                try:
                    self.blip_processor = BlipProcessor.from_pretrained(
                        "Salesforce/blip-image-captioning-base",
                        use_fast=True
                    )
                    self.blip_model = BlipForConditionalGeneration.from_pretrained(
                        "Salesforce/blip-image-captioning-base"
                    )
                    self.status_bar.showMessage("BLIP loaded")
                except:
                    self.status_bar.showMessage("BLIP not loaded")
                
                # Enable buttons
                self.upload_btn.setEnabled(True)
                self.test_cow_btn.setEnabled(True)
                self.test_cat_btn.setEnabled(True)
                self.test_dog_btn.setEnabled(True)
                
            except Exception as e:
                self.status_label.setText(f"✗ Error loading model: {str(e)[:100]}")
        else:
            self.status_label.setText("✗ classification.pt not found in current directory")
    
    def upload_image(self):
        """Upload an image for testing"""
        files, _ = QFileDialog.getOpenFileNames(
            self, "Select Test Image", "", 
            "Images (*.png *.jpg *.jpeg *.bmp)"
        )
        
        if files:
            self.test_image(files[0])
    
    def test_with_sample(self, animal_type):
        """Test with sample description (no actual image)"""
        if animal_type == 'cow':
            self.classifier_label.setText("Classifier: Simulating COW image")
            self.probs_label.setText("Probabilities: Cow: 95%, Not Cow: 5%")
            self.blip_label.setText("BLIP says: A brown and white cow grazing in a field")
            self.decision_label.setText("✓ CLASSIFIED AS: COW")
            self.decision_label.setStyleSheet("background-color: #90EE90; color: #006400; padding: 10px;")
        elif animal_type == 'cat':
            self.classifier_label.setText("Classifier: Simulating CAT image")
            self.probs_label.setText("Probabilities: Cow: 10%, Not Cow: 90%")
            self.blip_label.setText("BLIP says: A domestic cat sitting on a windowsill")
            self.decision_label.setText("✗ CLASSIFIED AS: NOT COW")
            self.decision_label.setStyleSheet("background-color: #FFB6C1; color: #8B0000; padding: 10px;")
        elif animal_type == 'dog':
            self.classifier_label.setText("Classifier: Simulating DOG image")
            self.probs_label.setText("Probabilities: Cow: 15%, Not Cow: 85%")
            self.blip_label.setText("BLIP says: A golden retriever playing fetch")
            self.decision_label.setText("✗ CLASSIFIED AS: NOT COW")
            self.decision_label.setStyleSheet("background-color: #FFB6C1; color: #8B0000; padding: 10px;")
    
    def test_image(self, image_path):
        """Test actual image with classifier"""
        try:
            # Display image
            pixmap = QPixmap(image_path)
            if not pixmap.isNull():
                scaled = pixmap.scaled(self.image_label.size() - QSize(20, 20), 
                                     Qt.KeepAspectRatio, Qt.SmoothTransformation)
                self.image_label.setPixmap(scaled)
            
            # Run classifier
            self.classifier_label.setText("Running classifier...")
            self.probs_label.setText("")
            self.blip_label.setText("")
            self.decision_label.setText("")
            
            # Run in thread
            thread = threading.Thread(target=self._test_image_thread, args=(image_path,), daemon=True)
            thread.start()
            
        except Exception as e:
            self.classifier_label.setText(f"Error: {str(e)}")
    
    def _test_image_thread(self, image_path):
        """Thread for testing image"""
        try:
            # Load image
            image = Image.open(image_path).convert('RGB')
            
            # Run classifier
            if self.model:
                results = self.model(image)
                
                # Get classification results
                for result in results:
                    probs = result.probs
                    
                    if probs is not None:
                        # Get all probabilities
                        all_probs = probs.data.tolist()
                        class_names = self.model.names
                        
                        # Format probabilities
                        prob_text = []
                        for i, prob in enumerate(all_probs):
                            class_name = class_names.get(i, f"Class {i}")
                            prob_text.append(f"{class_name}: {prob:.2%}")
                        
                        # Get top prediction
                        top_idx = probs.top1
                        top_conf = float(probs.top1conf)
                        top_class = class_names.get(top_idx, f"Class {top_idx}")
                        
                        # Update UI
                        QApplication.instance().postEvent(
                            self, 
                            UpdateClassifierResult(top_class, top_conf, prob_text)
                        )
                        
                        # Run BLIP
                        if self.blip_model and self.blip_processor:
                            self._run_blip(image, top_class)
                        
                        return
                    else:
                        QApplication.instance().postEvent(
                            self,
                            UpdateClassifierError("No probabilities returned from model")
                        )
                        return
            
            QApplication.instance().postEvent(
                self,
                UpdateClassifierError("Model not loaded or no results")
            )
            
        except Exception as e:
            QApplication.instance().postEvent(
                self,
                UpdateClassifierError(f"Error: {str(e)}")
            )
    
    def _run_blip(self, image, predicted_class):
        """Run BLIP on the image"""
        try:
            prompt = f"a photograph of a {predicted_class}"
            inputs = self.blip_processor(image, prompt, return_tensors="pt")
            
            with torch.no_grad():
                out = self.blip_model.generate(**inputs, max_length=50, num_beams=5)
            
            description = self.blip_processor.decode(out[0], skip_special_tokens=True)
            
            QApplication.instance().postEvent(
                self,
                UpdateBLIPResult(description)
            )
            
        except Exception as e:
            QApplication.instance().postEvent(
                self,
                UpdateBLIPResult(f"BLIP error: {str(e)}")
            )
    
    def clear_results(self):
        """Clear all results"""
        self.image_label.clear()
        self.image_label.setText("Image will appear here")
        self.classifier_label.setText("Classifier: Not run yet")
        self.probs_label.setText("Probabilities: ")
        self.blip_label.setText("BLIP says: ")
        self.decision_label.setText("")
        self.decision_label.setStyleSheet("")
    
    def customEvent(self, event):
        if isinstance(event, UpdateClassifierResult):
            self.update_classifier_ui(event.class_name, event.confidence, event.probabilities)
        elif isinstance(event, UpdateClassifierError):
            self.update_error_ui(event.error)
        elif isinstance(event, UpdateBLIPResult):
            self.update_blip_ui(event.description)
    
    def update_classifier_ui(self, class_name, confidence, probabilities):
        self.classifier_label.setText(f"Classifier says: {class_name} ({confidence:.2%})")
        self.probs_label.setText("Probabilities: " + " | ".join(probabilities))
        
        # Make decision
        class_lower = class_name.lower()
        if 'cow' in class_lower or 'yes' in class_lower or 'true' in class_lower:
            self.decision_label.setText("✓ CLASSIFIED AS: COW")
            self.decision_label.setStyleSheet("background-color: #90EE90; color: #006400; padding: 10px; font-size: 16pt;")
        else:
            self.decision_label.setText("✗ CLASSIFIED AS: NOT COW")
            self.decision_label.setStyleSheet("background-color: #FFB6C1; color: #8B0000; padding: 10px; font-size: 16pt;")
        
        self.status_bar.showMessage(f"Classification: {class_name}")
    
    def update_error_ui(self, error):
        self.classifier_label.setText(f"Error: {error}")
        self.decision_label.setText("⚠ CLASSIFICATION FAILED")
        self.decision_label.setStyleSheet("background-color: #FFFACD; color: #8B8000; padding: 10px; font-size: 16pt;")
    
    def update_blip_ui(self, description):
        self.blip_label.setText(f"BLIP says: {description}")


class UpdateClassifierResult(QEvent):
    EVENT_TYPE = QEvent.Type(QEvent.registerEventType())
    
    def __init__(self, class_name, confidence, probabilities):
        super().__init__(self.EVENT_TYPE)
        self.class_name = class_name
        self.confidence = confidence
        self.probabilities = probabilities


class UpdateClassifierError(QEvent):
    EVENT_TYPE = QEvent.Type(QEvent.registerEventType())
    
    def __init__(self, error):
        super().__init__(self.EVENT_TYPE)
        self.error = error


class UpdateBLIPResult(QEvent):
    EVENT_TYPE = QEvent.Type(QEvent.registerEventType())
    
    def __init__(self, description):
        super().__init__(self.EVENT_TYPE)
        self.description = description


def main():
    app = QApplication(sys.argv)
    app.setStyle('Fusion')
    
    window = DebugClassifierApp()
    window.show()
    
    sys.exit(app.exec_())


if __name__ == '__main__':
    main()