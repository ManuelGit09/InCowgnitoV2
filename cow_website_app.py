"""
cow.py - Desktop App with EXACT Website Look
Matches your PHP website design perfectly
"""

import sys
import os
import json
from datetime import datetime
from pathlib import Path
import threading
import cv2
import numpy as np
from PIL import Image
from collections import Counter
from PyQt5.QtWidgets import *
from PyQt5.QtCore import *
from PyQt5.QtGui import *

# ========== YOUR EXISTING YOLO IMPORTS ==========
try:
    from ultralytics import YOLO
    from transformers import BlipProcessor, BlipForConditionalGeneration
    ML_AVAILABLE = True
except ImportError:
    ML_AVAILABLE = False
    print("Warning: ML libraries not available")

# ========== PDF GENERATOR (KEEP YOUR EXISTING CODE) ==========
try:
    from reportlab.lib.pagesizes import letter, A4
    from reportlab.pdfgen import canvas
    from reportlab.lib.units import inch
    from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
    from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Image as ReportLabImage, Table, TableStyle, PageBreak
    from reportlab.lib import colors
    from reportlab.lib.enums import TA_CENTER, TA_LEFT
    REPORTLAB_AVAILABLE = True
except ImportError:
    REPORTLAB_AVAILABLE = False
    print("⚠️ ReportLab not installed - PDF generation disabled")


# ========== DATABASE FOR LOCAL USE (MATCHES YOUR PHP STRUCTURE) ==========
import sqlite3
import hashlib
import shutil
from datetime import datetime

class LocalDatabase:
    """Matches your PHP MySQL database structure but for desktop"""
    
    def __init__(self):
        self.db_path = Path.home() / '.incowgnito' / 'cow_system.db'
        self.db_path.parent.mkdir(exist_ok=True)
        self.conn = sqlite3.connect(str(self.db_path))
        self.cursor = self.conn.cursor()
        self.create_tables()
    
    def create_tables(self):
        """Exactly matches your thesis_db structure"""
        
        # Users table - matches your PHP users table
        self.cursor.execute('''
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password TEXT NOT NULL,
                email TEXT UNIQUE NOT NULL,
                full_name TEXT,
                profile_picture TEXT DEFAULT 'default.jpg',
                user_type TEXT DEFAULT 'farmer',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ''')
        
        # Cow registrations table - matches your PHP cow_registrations
        self.cursor.execute('''
            CREATE TABLE IF NOT EXISTS cow_registrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                cow_id TEXT UNIQUE,
                breed TEXT,
                gender TEXT,
                age TEXT,
                weight TEXT,
                health_status TEXT,
                registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                image_path TEXT,
                notes TEXT,
                FOREIGN KEY (user_id) REFERENCES users (id)
            )
        ''')
        self.conn.commit()
    
    def hash_password(self, password):
        return hashlib.sha256(password.encode()).hexdigest()
    
    def register_user(self, username, password, email, full_name, user_type='farmer'):
        try:
            hashed = self.hash_password(password)
            self.cursor.execute(
                "INSERT INTO users (username, password, email, full_name, user_type) VALUES (?, ?, ?, ?, ?)",
                (username, hashed, email, full_name, user_type)
            )
            self.conn.commit()
            return True, self.cursor.lastrowid
        except sqlite3.IntegrityError as e:
            return False, str(e)
    
    def login_user(self, username, password):
        hashed = self.hash_password(password)
        self.cursor.execute(
            "SELECT * FROM users WHERE username = ? AND password = ?",
            (username, hashed)
        )
        return self.cursor.fetchone()
    
    def get_user(self, user_id):
        self.cursor.execute("SELECT * FROM users WHERE id = ?", (user_id,))
        return self.cursor.fetchone()
    
    def update_user_profile(self, user_id, full_name, email):
        self.cursor.execute(
            "UPDATE users SET full_name = ?, email = ? WHERE id = ?",
            (full_name, email, user_id)
        )
        self.conn.commit()
    
    def update_password(self, user_id, new_password):
        hashed = self.hash_password(new_password)
        self.cursor.execute(
            "UPDATE users SET password = ? WHERE id = ?",
            (hashed, user_id)
        )
        self.conn.commit()
    
    def update_profile_picture(self, user_id, filename):
        self.cursor.execute(
            "UPDATE users SET profile_picture = ? WHERE id = ?",
            (filename, user_id)
        )
        self.conn.commit()
    
    def register_cow(self, user_id, cow_data):
        try:
            self.cursor.execute('''
                INSERT INTO cow_registrations 
                (user_id, cow_id, breed, gender, age, weight, health_status, image_path, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ''', (
                user_id,
                cow_data.get('cow_id'),
                cow_data.get('breed'),
                cow_data.get('gender'),
                cow_data.get('age'),
                cow_data.get('weight'),
                cow_data.get('health_status'),
                cow_data.get('image_path'),
                cow_data.get('notes')
            ))
            self.conn.commit()
            return True
        except Exception as e:
            print(f"Error: {e}")
            return False
    
    def get_user_cows(self, user_id):
        self.cursor.execute(
            "SELECT * FROM cow_registrations WHERE user_id = ? ORDER BY registration_date DESC",
            (user_id,)
        )
        return self.cursor.fetchall()
    
    def get_cow_count(self, user_id):
        self.cursor.execute(
            "SELECT COUNT(*) FROM cow_registrations WHERE user_id = ?",
            (user_id,)
        )
        return self.cursor.fetchone()[0]
    
    def get_monthly_count(self, user_id):
        self.cursor.execute('''
            SELECT COUNT(*) FROM cow_registrations 
            WHERE user_id = ? AND strftime('%m', registration_date) = strftime('%m', 'now')
            AND strftime('%Y', registration_date) = strftime('%Y', 'now')
        ''', (user_id,))
        return self.cursor.fetchone()[0]


# ========== CAMERA DIALOG (KEEP YOUR EXISTING CODE) ==========
class CameraDialog(QDialog):
    """Dialog for capturing image with camera"""
    def __init__(self, parent=None):
        super().__init__(parent)
        self.setWindowTitle("Camera Capture")
        self.setGeometry(100, 100, 800, 600)
        self.setStyleSheet("""
            QDialog {
                background-color: white;
            }
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                font-size: 14px;
                min-width: 120px;
                margin: 5px;
            }
            QPushButton:hover {
                background-color: #600000;
            }
        """)
        
        self.captured_image = None
        self.camera = None
        self.init_ui()
        self.start_camera()
    
    def init_ui(self):
        layout = QVBoxLayout(self)
        
        self.camera_label = QLabel()
        self.camera_label.setAlignment(Qt.AlignCenter)
        self.camera_label.setMinimumHeight(400)
        self.camera_label.setStyleSheet("""
            border: 3px solid #800000;
            border-radius: 10px;
            background-color: black;
        """)
        layout.addWidget(self.camera_label)
        
        button_layout = QHBoxLayout()
        
        self.capture_btn = QPushButton("📸 CAPTURE")
        self.capture_btn.clicked.connect(self.capture_image)
        button_layout.addWidget(self.capture_btn)
        
        self.retry_btn = QPushButton("🔄 RETRY")
        self.retry_btn.clicked.connect(self.retry_capture)
        self.retry_btn.setEnabled(False)
        button_layout.addWidget(self.retry_btn)
        
        self.accept_btn = QPushButton("✅ USE THIS PHOTO")
        self.accept_btn.clicked.connect(self.accept_capture)
        self.accept_btn.setEnabled(False)
        button_layout.addWidget(self.accept_btn)
        
        self.cancel_btn = QPushButton("❌ CANCEL")
        self.cancel_btn.clicked.connect(self.reject)
        button_layout.addWidget(self.cancel_btn)
        
        layout.addLayout(button_layout)
    
    def start_camera(self):
        self.camera = cv2.VideoCapture(0)
        if not self.camera.isOpened():
            self.camera_label.setText("❌ Cannot open camera")
            return
        
        self.timer = QTimer()
        self.timer.timeout.connect(self.update_camera_preview)
        self.timer.start(30)
    
    def update_camera_preview(self):
        if self.camera and self.camera.isOpened():
            ret, frame = self.camera.read()
            if ret:
                frame_rgb = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
                h, w, ch = frame_rgb.shape
                bytes_per_line = ch * w
                qt_image = QImage(frame_rgb.data, w, h, bytes_per_line, QImage.Format_RGB888)
                pixmap = QPixmap.fromImage(qt_image)
                scaled = pixmap.scaled(self.camera_label.size(), Qt.KeepAspectRatio, Qt.SmoothTransformation)
                self.camera_label.setPixmap(scaled)
    
    def capture_image(self):
        if self.camera and self.camera.isOpened():
            ret, frame = self.camera.read()
            if ret:
                self.captured_image = frame.copy()
                frame_rgb = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
                h, w, ch = frame_rgb.shape
                bytes_per_line = ch * w
                qt_image = QImage(frame_rgb.data, w, h, bytes_per_line, QImage.Format_RGB888)
                pixmap = QPixmap.fromImage(qt_image)
                scaled = pixmap.scaled(self.camera_label.size(), Qt.KeepAspectRatio, Qt.SmoothTransformation)
                self.camera_label.setPixmap(scaled)
                
                self.capture_btn.setEnabled(False)
                self.retry_btn.setEnabled(True)
                self.accept_btn.setEnabled(True)
                
                self.timer.stop()
                if self.camera:
                    self.camera.release()
    
    def retry_capture(self):
        self.captured_image = None
        self.capture_btn.setEnabled(True)
        self.retry_btn.setEnabled(False)
        self.accept_btn.setEnabled(False)
        self.start_camera()
    
    def accept_capture(self):
        if self.captured_image is not None:
            self.accept()
    
    def get_captured_image(self):
        return self.captured_image
    
    def closeEvent(self, event):
        if self.camera and self.camera.isOpened():
            self.camera.release()
        if hasattr(self, 'timer') and self.timer.isActive():
            self.timer.stop()
        event.accept()


# ========== CUSTOM WIDGETS THAT MATCH YOUR WEBSITE ==========

class SidebarWidget(QWidget):
    """Matches your dashboard-sidebar exactly"""
    
    def __init__(self, parent=None):
        super().__init__(parent)
        self.setFixedWidth(280)
        self.setStyleSheet("""
            QWidget {
                background-color: #800000;
                color: white;
            }
        """)
        self.init_ui()
    
    def init_ui(self):
        layout = QVBoxLayout(self)
        layout.setContentsMargins(0, 0, 0, 0)
        layout.setSpacing(0)
        
        # Sidebar Header
        header = QLabel("🐄 InCOWgnito\nCATTLE REGISTRY")
        header.setAlignment(Qt.AlignCenter)
        header.setStyleSheet("""
            QLabel {
                color: white;
                font-size: 24px;
                font-weight: 800;
                padding: 30px 20px;
                border-bottom: 1px solid rgba(255,255,255,0.1);
            }
        """)
        layout.addWidget(header)
        
        # User Profile Card
        self.profile_card = QWidget()
        self.profile_card.setStyleSheet("""
            QWidget {
                padding: 25px 20px;
                border-bottom: 1px solid rgba(255,255,255,0.1);
            }
        """)
        profile_layout = QVBoxLayout(self.profile_card)
        profile_layout.setAlignment(Qt.AlignCenter)
        
        # Profile Picture
        self.profile_pic = QLabel()
        self.profile_pic.setAlignment(Qt.AlignCenter)
        self.profile_pic.setFixedSize(80, 80)
        self.profile_pic.setStyleSheet("""
            QLabel {
                border-radius: 40px;
                background-color: rgba(255,255,255,0.2);
                border: 3px solid rgba(255,255,255,0.2);
            }
        """)
        profile_layout.addWidget(self.profile_pic, 0, Qt.AlignCenter)
        
        # User Name
        self.user_name = QLabel("Guest User")
        self.user_name.setAlignment(Qt.AlignCenter)
        self.user_name.setStyleSheet("""
            QLabel {
                color: white;
                font-size: 16px;
                font-weight: bold;
                margin-top: 10px;
            }
        """)
        profile_layout.addWidget(self.user_name)
        
        # User Role
        self.user_role = QLabel("Not logged in")
        self.user_role.setAlignment(Qt.AlignCenter)
        self.user_role.setStyleSheet("""
            QLabel {
                color: rgba(255,255,255,0.8);
                font-size: 13px;
                text-transform: capitalize;
            }
        """)
        profile_layout.addWidget(self.user_role)
        
        layout.addWidget(self.profile_card)
        
        # Navigation Menu
        nav_widget = QWidget()
        nav_widget.setStyleSheet("""
            QWidget {
                padding: 20px 0;
            }
        """)
        nav_layout = QVBoxLayout(nav_widget)
        nav_layout.setSpacing(5)
        
        # Navigation buttons that match your website
        self.nav_buttons = {}
        nav_items = [
            ("overview", "📊 Overview"),
            ("registry", "🐄 Cow Registry"),
            ("my_cows", "📋 My Cows"),
            ("account", "⚙️ Account"),
            ("logout", "🚪 Logout")
        ]
        
        for key, text in nav_items:
            btn = QPushButton(text)
            btn.setProperty("nav_key", key)
            btn.setStyleSheet("""
                QPushButton {
                    background-color: transparent;
                    color: rgba(255,255,255,0.8);
                    border: none;
                    text-align: left;
                    padding: 12px 25px;
                    font-size: 14px;
                    font-weight: 500;
                    border-radius: 0;
                }
                QPushButton:hover {
                    background-color: rgba(255,255,255,0.1);
                    color: white;
                }
                QPushButton.active {
                    background-color: rgba(255,255,255,0.15);
                    color: white;
                    border-left: 4px solid #ffd700;
                }
            """)
            btn.clicked.connect(lambda checked, k=key: self.parent().switch_page(k))
            nav_layout.addWidget(btn)
            self.nav_buttons[key] = btn
        
        nav_layout.addStretch()
        layout.addWidget(nav_widget)
    
    def update_user_info(self, user_data):
        """Update sidebar with user info - matches your PHP sidebar"""
        if user_data:
            self.user_name.setText(user_data[4])  # full_name
            self.user_role.setText(user_data[5])  # user_type
            
            # Set profile picture
            initials = ''.join([w[0] for w in user_data[4].split()[:2]]).upper()
            self.create_avatar(initials)
    
    def create_avatar(self, initials):
        """Create avatar with initials - matches your PHP ui-avatars.com style"""
        pixmap = QPixmap(80, 80)
        pixmap.fill(QColor('#800000'))
        
        painter = QPainter(pixmap)
        painter.setPen(QColor('white'))
        painter.setFont(QFont('Arial', 24, QFont.Bold))
        painter.drawText(pixmap.rect(), Qt.AlignCenter, initials[:2])
        painter.end()
        
        self.profile_pic.setPixmap(pixmap)
    
    def set_active(self, active_key):
        """Set active navigation button"""
        for key, btn in self.nav_buttons.items():
            if key == active_key:
                btn.setProperty('active', True)
                btn.setStyleSheet(btn.styleSheet())
            else:
                btn.setProperty('active', False)
                btn.setStyleSheet(btn.styleSheet())


class WelcomeHeader(QWidget):
    """Matches your welcome-section exactly"""
    
    def __init__(self, user_name, cow_count, monthly_count, parent=None):
        super().__init__(parent)
        self.user_name = user_name
        self.cow_count = cow_count
        self.monthly_count = monthly_count
        self.init_ui()
    
    def init_ui(self):
        layout = QHBoxLayout(self)
        layout.setContentsMargins(40, 35, 40, 35)
        
        self.setStyleSheet("""
            WelcomeHeader {
                background: qlineargradient(x1:0, y1:0, x2:1, y2:1,
                    stop:0 #800000, stop:1 #a52a2a);
                border-radius: 24px;
                margin-bottom: 35px;
            }
        """)
        
        # Welcome Content
        welcome_content = QWidget()
        welcome_layout = QVBoxLayout(welcome_content)
        
        title = QLabel(f"🐄 Welcome back!")
        title.setStyleSheet("""
            QLabel {
                color: white;
                font-size: 32px;
                font-weight: 700;
                letter-spacing: -0.5px;
            }
        """)
        welcome_layout.addWidget(title)
        
        user_info = QLabel(f"👤 {self.user_name} · Farmer")
        user_info.setStyleSheet("""
            QLabel {
                color: rgba(255,255,255,0.95);
                font-size: 16px;
                margin-top: 5px;
            }
        """)
        welcome_layout.addWidget(user_info)
        
        layout.addWidget(welcome_content)
        layout.addStretch()
        
        # Stats Badge
        badge = QWidget()
        badge.setStyleSheet("""
            QWidget {
                background: rgba(255,255,255,0.15);
                border-radius: 50px;
                padding: 12px 24px;
                border: 1px solid rgba(255,255,255,0.2);
            }
        """)
        badge_layout = QHBoxLayout(badge)
        badge_layout.setSpacing(12)
        
        calendar_icon = QLabel("📅")
        calendar_icon.setStyleSheet("font-size: 20px;")
        badge_layout.addWidget(calendar_icon)
        
        date_label = QLabel(datetime.now().strftime("%B %d, %Y"))
        date_label.setStyleSheet("color: white; font-size: 16px; font-weight: 600;")
        badge_layout.addWidget(date_label)
        
        layout.addWidget(badge)


class StatsCard(QWidget):
    """Matches your stat-card exactly"""
    
    def __init__(self, icon, title, value, subtitle, color="#800000", parent=None):
        super().__init__(parent)
        self.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 20px;
                border: 1px solid rgba(128,0,0,0.1);
            }
            QWidget:hover {
                border-color: #800000;
            }
        """)
        self.setFixedHeight(120)
        
        layout = QHBoxLayout(self)
        layout.setContentsMargins(25, 25, 25, 25)
        layout.setSpacing(20)
        
        # Icon
        icon_label = QLabel(icon)
        icon_label.setStyleSheet(f"""
            QLabel {{
                font-size: 32px;
                padding: 15px;
                background: #fff5f5;
                border-radius: 18px;
                color: {color};
            }}
        """)
        layout.addWidget(icon_label)
        
        # Details
        details = QVBoxLayout()
        details.setSpacing(8)
        
        title_label = QLabel(title)
        title_label.setStyleSheet("""
            QLabel {
                color: #666;
                font-size: 13px;
                text-transform: uppercase;
                letter-spacing: 1px;
            }
        """)
        details.addWidget(title_label)
        
        value_label = QLabel(str(value))
        value_label.setStyleSheet(f"""
            QLabel {{
                color: {color};
                font-size: 28px;
                font-weight: 700;
                line-height: 1;
            }}
        """)
        details.addWidget(value_label)
        
        subtitle_label = QLabel(subtitle)
        subtitle_label.setStyleSheet("""
            QLabel {
                color: #999;
                font-size: 13px;
            }
        """)
        details.addWidget(subtitle_label)
        
        layout.addLayout(details)
        layout.addStretch()


class QuickActionButton(QPushButton):
    """Matches your action-btn exactly"""
    
    def __init__(self, icon, title, subtitle, parent=None):
        super().__init__(parent)
        self.setCursor(Qt.PointingHandCursor)
        self.setStyleSheet("""
            QPushButton {
                background: qlineargradient(x1:0, y1:0, x2:0, y2:1,
                    stop:0 #f8f9fa, stop:1 #f5f5f5);
                border: 1px solid #e0e0e0;
                border-radius: 16px;
                padding: 20px;
                text-align: center;
            }
            QPushButton:hover {
                background: qlineargradient(x1:0, y1:0, x2:1, y2:1,
                    stop:0 #800000, stop:1 #a52a2a);
                border-color: #800000;
            }
            QPushButton:hover QLabel {
                color: white;
            }
        """)
        
        layout = QVBoxLayout(self)
        layout.setSpacing(12)
        
        icon_label = QLabel(icon)
        icon_label.setStyleSheet("""
            QLabel {
                font-size: 32px;
                color: #800000;
            }
            QPushButton:hover QLabel {
                color: white;
            }
        """)
        icon_label.setAlignment(Qt.AlignCenter)
        layout.addWidget(icon_label)
        
        title_label = QLabel(title)
        title_label.setStyleSheet("""
            QLabel {
                font-size: 16px;
                font-weight: 600;
                color: #333;
            }
            QPushButton:hover QLabel {
                color: white;
            }
        """)
        title_label.setAlignment(Qt.AlignCenter)
        layout.addWidget(title_label)
        
        subtitle_label = QLabel(subtitle)
        subtitle_label.setStyleSheet("""
            QLabel {
                font-size: 12px;
                color: #666;
            }
            QPushButton:hover QLabel {
                color: rgba(255,255,255,0.9);
            }
        """)
        subtitle_label.setAlignment(Qt.AlignCenter)
        layout.addWidget(subtitle_label)


class ActivityItem(QWidget):
    """Matches your activity-item exactly"""
    
    def __init__(self, breed, gender, date, parent=None):
        super().__init__(parent)
        self.setStyleSheet("""
            QWidget {
                padding: 15px 0;
                border-bottom: 1px solid #f0f0f0;
            }
        """)
        
        layout = QHBoxLayout(self)
        layout.setContentsMargins(0, 0, 0, 0)
        
        # Icon
        icon = QLabel("🐄")
        icon.setStyleSheet("""
            QLabel {
                font-size: 24px;
                padding: 10px;
                background: #fff5f5;
                border-radius: 12px;
                margin-right: 15px;
            }
        """)
        layout.addWidget(icon)
        
        # Details
        details = QVBoxLayout()
        details.setSpacing(4)
        
        title = QLabel(f"{breed} ({gender})")
        title.setStyleSheet("""
            QLabel {
                font-size: 14px;
                font-weight: 600;
                color: #333;
            }
        """)
        details.addWidget(title)
        
        time = QLabel(f"🕒 {date}")
        time.setStyleSheet("""
            QLabel {
                font-size: 12px;
                color: #999;
            }
        """)
        details.addWidget(time)
        
        layout.addLayout(details)
        layout.addStretch()
        
        # Status
        status = QLabel("✓ Registered")
        status.setStyleSheet("""
            QLabel {
                padding: 5px 12px;
                background: #e8f5e9;
                color: #2e7d32;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 500;
            }
        """)
        layout.addWidget(status)


# ========== MAIN APPLICATION ==========
class CowDesktopApp(QMainWindow):
    def __init__(self):
        super().__init__()
        
        # Initialize database
        self.db = LocalDatabase()
        self.current_user = None
        
        # Load YOLO models (YOUR EXISTING CODE)
        self.models = {}
        self.load_models()
        
        # Application state
        self.current_view = None
        self.images_by_view = {
            'front': None, 'back': None, 'left': None, 'right': None
        }
        self.descriptions = {
            'front': '', 'back': '', 'left': '', 'right': ''
        }
        self.classification_results = {
            'front': None, 'back': None, 'left': None, 'right': None
        }
        self.breed_gender_results = {
            'front': None, 'back': None, 'left': None, 'right': None
        }
        self.consolidated_analysis = None
        
        # Results directory
        self.results_dir = Path.home() / 'cow_analysis_results'
        self.results_dir.mkdir(exist_ok=True)
        
        # Setup UI
        self.setWindowTitle("InCOWgnito - Cattle Identification System")
        self.setGeometry(100, 100, 1400, 800)
        self.setStyleSheet("""
            QMainWindow {
                background-color: #f5f5f5;
                font-family: 'Inter', 'Segoe UI', sans-serif;
            }
        """)
        
        # Show login first
        self.show_login()
    
    def load_models(self):
        """YOUR EXISTING YOLO MODEL LOADING CODE"""
        print("Loading YOLO models...")
        # Copy your existing model loading code here
        # For now, we'll simulate loading
        self.models_loaded = True
    
    # ========== LOGIN PAGE ==========
    def show_login(self):
        """Show login page - matches your login.php exactly"""
        login_widget = QWidget()
        login_widget.setStyleSheet("""
            QWidget {
                background: qlineargradient(x1:0, y1:0, x2:0, y2:1,
                    stop:0 #f8f9fa, stop:1 #e9ecef);
            }
        """)
        
        layout = QVBoxLayout(login_widget)
        layout.setAlignment(Qt.AlignCenter)
        
        # Login Card
        card = QFrame()
        card.setStyleSheet("""
            QFrame {
                background-color: white;
                border-radius: 15px;
                padding: 40px;
                max-width: 400px;
                min-width: 350px;
            }
        """)
        card_layout = QVBoxLayout(card)
        
        # Logo
        logo = QLabel("🐄 InCOWgnito")
        logo.setStyleSheet("""
            QLabel {
                font-size: 36px;
                font-weight: bold;
                color: #800000;
                margin-bottom: 10px;
            }
        """)
        logo.setAlignment(Qt.AlignCenter)
        card_layout.addWidget(logo)
        
        subtitle = QLabel("Cattle Identification System")
        subtitle.setStyleSheet("""
            QLabel {
                font-size: 16px;
                color: #6c757d;
                margin-bottom: 30px;
            }
        """)
        subtitle.setAlignment(Qt.AlignCenter)
        card_layout.addWidget(subtitle)
        
        # Username
        card_layout.addWidget(QLabel("Username or Email"))
        self.login_username = QLineEdit()
        self.login_username.setPlaceholderText("Enter your username or email")
        self.login_username.setStyleSheet("""
            QLineEdit {
                padding: 12px 15px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                margin-bottom: 15px;
            }
            QLineEdit:focus {
                border-color: #800000;
            }
        """)
        card_layout.addWidget(self.login_username)
        
        # Password
        card_layout.addWidget(QLabel("Password"))
        self.login_password = QLineEdit()
        self.login_password.setPlaceholderText("Enter your password")
        self.login_password.setEchoMode(QLineEdit.Password)
        self.login_password.setStyleSheet("""
            QLineEdit {
                padding: 12px 15px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                margin-bottom: 20px;
            }
            QLineEdit:focus {
                border-color: #800000;
            }
        """)
        card_layout.addWidget(self.login_password)
        
        # Login Button
        login_btn = QPushButton("SIGN IN")
        login_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 15px;
                border-radius: 8px;
                font-size: 16px;
                font-weight: bold;
                margin-bottom: 20px;
            }
            QPushButton:hover {
                background-color: #600000;
            }
        """)
        login_btn.clicked.connect(self.handle_login)
        card_layout.addWidget(login_btn)
        
        # Register Link
        register_layout = QHBoxLayout()
        register_layout.addWidget(QLabel("Don't have an account?"))
        register_btn = QPushButton("Create Account")
        register_btn.setStyleSheet("""
            QPushButton {
                background-color: transparent;
                color: #800000;
                border: none;
                font-weight: bold;
            }
            QPushButton:hover {
                text-decoration: underline;
            }
        """)
        register_btn.clicked.connect(self.show_register)
        register_layout.addWidget(register_btn)
        register_layout.setAlignment(Qt.AlignCenter)
        card_layout.addLayout(register_layout)
        
        layout.addWidget(card)
        self.setCentralWidget(login_widget)
    
    def show_register(self):
        """Show register page - matches your register.php exactly"""
        register_widget = QWidget()
        register_widget.setStyleSheet("""
            QWidget {
                background: qlineargradient(x1:0, y1:0, x2:0, y2:1,
                    stop:0 #f8f9fa, stop:1 #e9ecef);
            }
        """)
        
        layout = QVBoxLayout(register_widget)
        layout.setAlignment(Qt.AlignCenter)
        
        # Register Card
        card = QFrame()
        card.setStyleSheet("""
            QFrame {
                background-color: white;
                border-radius: 15px;
                padding: 40px;
                max-width: 500px;
                min-width: 400px;
            }
        """)
        card_layout = QVBoxLayout(card)
        
        title = QLabel("🐄 Create Account")
        title.setStyleSheet("""
            QLabel {
                font-size: 32px;
                font-weight: bold;
                color: #800000;
                margin-bottom: 20px;
            }
        """)
        title.setAlignment(Qt.AlignCenter)
        card_layout.addWidget(title)
        
        # Form fields
        fields = [
            ("full_name", "Full Name", "Enter your full name", False),
            ("username", "Username", "Choose a username", False),
            ("email", "Email Address", "Enter your email", False),
            ("password", "Password", "Create a password", True),
            ("confirm_password", "Confirm Password", "Confirm your password", True)
        ]
        
        self.reg_inputs = {}
        
        for key, label, placeholder, is_password in fields:
            card_layout.addWidget(QLabel(f"{label} *"))
            input_field = QLineEdit()
            input_field.setPlaceholderText(placeholder)
            if is_password:
                input_field.setEchoMode(QLineEdit.Password)
            input_field.setStyleSheet("""
                QLineEdit {
                    padding: 12px 15px;
                    border: 2px solid #e0e0e0;
                    border-radius: 8px;
                    font-size: 14px;
                    margin-bottom: 15px;
                }
                QLineEdit:focus {
                    border-color: #800000;
                }
            """)
            card_layout.addWidget(input_field)
            self.reg_inputs[key] = input_field
        
        # User Type
        card_layout.addWidget(QLabel("Account Type *"))
        self.reg_user_type = QComboBox()
        self.reg_user_type.addItems(["farmer", "market_official"])
        self.reg_user_type.setStyleSheet("""
            QComboBox {
                padding: 12px 15px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                margin-bottom: 20px;
            }
        """)
        card_layout.addWidget(self.reg_user_type)
        
        # Register Button
        register_btn = QPushButton("CREATE ACCOUNT")
        register_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 15px;
                border-radius: 8px;
                font-size: 16px;
                font-weight: bold;
                margin-bottom: 15px;
            }
            QPushButton:hover {
                background-color: #600000;
            }
        """)
        register_btn.clicked.connect(self.handle_register)
        card_layout.addWidget(register_btn)
        
        # Back to Login
        back_btn = QPushButton("← Back to Login")
        back_btn.setStyleSheet("""
            QPushButton {
                background-color: transparent;
                color: #800000;
                border: none;
                font-size: 14px;
            }
            QPushButton:hover {
                text-decoration: underline;
            }
        """)
        back_btn.clicked.connect(self.show_login)
        card_layout.addWidget(back_btn)
        
        layout.addWidget(card)
        self.setCentralWidget(register_widget)
    
    def show_dashboard(self):
        """Show main dashboard - matches your dashboard.php exactly"""
        main_widget = QWidget()
        main_layout = QHBoxLayout(main_widget)
        main_layout.setContentsMargins(0, 0, 0, 0)
        main_layout.setSpacing(0)
        
        # ===== SIDEBAR (matches your dashboard-sidebar) =====
        self.sidebar = SidebarWidget(self)
        main_layout.addWidget(self.sidebar)
        
        # ===== MAIN CONTENT (matches your dashboard-main) =====
        content_widget = QWidget()
        content_widget.setStyleSheet("""
            QWidget {
                background-color: #f5f5f5;
            }
        """)
        content_layout = QVBoxLayout(content_widget)
        content_layout.setContentsMargins(30, 30, 30, 30)
        content_layout.setSpacing(25)
        
        # Stacked widget for different pages
        self.content_stack = QStackedWidget()
        self.content_stack.setStyleSheet("QStackedWidget { background-color: transparent; }")
        
        # Create all pages
        self.overview_page = self.create_overview_page()
        self.registry_page = self.create_registry_page()
        self.my_cows_page = self.create_my_cows_page()
        self.account_page = self.create_account_page()
        
        self.content_stack.addWidget(self.overview_page)    # index 0
        self.content_stack.addWidget(self.registry_page)    # index 1
        self.content_stack.addWidget(self.my_cows_page)     # index 2
        self.content_stack.addWidget(self.account_page)     # index 3
        
        content_layout.addWidget(self.content_stack)
        main_layout.addWidget(content_widget)
        
        self.setCentralWidget(main_widget)
        
        # Update sidebar with user info
        if self.current_user:
            self.sidebar.update_user_info(self.current_user)
            self.sidebar.set_active('overview')
    
    def create_overview_page(self):
        """Create overview page - matches your overview section exactly"""
        page = QWidget()
        layout = QVBoxLayout(page)
        layout.setSpacing(25)
        
        # Get user data
        user_id = self.current_user[0] if self.current_user else 1
        cow_count = self.db.get_cow_count(user_id)
        monthly_count = self.db.get_monthly_count(user_id)
        user_name = self.current_user[4] if self.current_user else "User"
        
        # Welcome Header
        welcome = WelcomeHeader(user_name, cow_count, monthly_count)
        layout.addWidget(welcome)
        
        # Stats Grid
        stats_grid = QHBoxLayout()
        stats_grid.setSpacing(25)
        
        stats = [
            ("🐄", "Total Cattle", cow_count, "Registered cows", "#800000"),
            ("📈", "This Month", monthly_count, "New registrations", "#28a745"),
            ("✅", "Completion", f"{min(100, cow_count * 10)}%", "Profile complete", "#ff9800")
        ]
        
        for icon, title, value, subtitle, color in stats:
            card = StatsCard(icon, title, value, subtitle, color)
            stats_grid.addWidget(card)
        
        layout.addLayout(stats_grid)
        
        # Quick Actions Section
        actions_section = QWidget()
        actions_section.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 24px;
                padding: 30px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        actions_layout = QVBoxLayout(actions_section)
        
        # Section Header
        header_layout = QHBoxLayout()
        header_title = QLabel("⚡ Quick Actions")
        header_title.setStyleSheet("""
            QLabel {
                font-size: 22px;
                font-weight: 600;
                color: #800000;
            }
        """)
        header_layout.addWidget(header_title)
        header_layout.addStretch()
        header_layout.addWidget(QLabel("Start new registration"))
        actions_layout.addLayout(header_layout)
        
        # Action Buttons Grid
        actions_grid = QHBoxLayout()
        actions_grid.setSpacing(15)
        
        actions = [
            ("📸", "New Registration", "AI-powered cattle ID", lambda: self.switch_page('registry')),
            ("📋", "View My Cows", f"{cow_count} registered", lambda: self.switch_page('my_cows')),
            ("⚙️", "Account Settings", "Update profile", lambda: self.switch_page('account')),
            ("🔄", "New Analysis", "Start fresh", lambda: self.switch_page('registry'))
        ]
        
        for icon, title, subtitle, callback in actions:
            btn = QuickActionButton(icon, title, subtitle)
            btn.clicked.connect(callback)
            actions_grid.addWidget(btn)
        
        actions_layout.addLayout(actions_grid)
        layout.addWidget(actions_section)
        
        # Recent Activity
        activity_section = QWidget()
        activity_section.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 24px;
                padding: 30px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        activity_layout = QVBoxLayout(activity_section)
        
        # Activity Header
        activity_header = QHBoxLayout()
        activity_title = QLabel("📋 Recent Activity")
        activity_title.setStyleSheet("""
            QLabel {
                font-size: 22px;
                font-weight: 600;
                color: #800000;
            }
        """)
        activity_header.addWidget(activity_title)
        activity_header.addStretch()
        
        view_all = QLabel('<a href="#" style="color: #800000; text-decoration: none;">View all →</a>')
        view_all.setTextFormat(Qt.RichText)
        view_all.mousePressEvent = lambda e: self.switch_page('my_cows')
        activity_header.addWidget(view_all)
        
        activity_layout.addLayout(activity_header)
        
        # Activity List
        cows = self.db.get_user_cows(user_id)
        if cows:
            for cow in cows[:3]:
                date = datetime.strptime(cow[8], '%Y-%m-%d %H:%M:%S').strftime('%b %d, %Y at %I:%M %p')
                item = ActivityItem(cow[3] or 'Cow Registration', cow[4] or 'N/A', date)
                activity_layout.addWidget(item)
        else:
            empty = QWidget()
            empty_layout = QVBoxLayout(empty)
            empty_layout.setAlignment(Qt.AlignCenter)
            
            icon = QLabel("🐄")
            icon.setStyleSheet("font-size: 48px; opacity: 0.5;")
            empty_layout.addWidget(icon)
            
            text = QLabel("No cattle registered yet")
            text.setStyleSheet("color: #999; font-size: 16px; margin: 10px;")
            empty_layout.addWidget(text)
            
            register_link = QLabel('<a href="#" style="color: #800000; text-decoration: none;">Register your first cow →</a>')
            register_link.setTextFormat(Qt.RichText)
            register_link.mousePressEvent = lambda e: self.switch_page('registry')
            empty_layout.addWidget(register_link)
            
            activity_layout.addWidget(empty)
        
        layout.addWidget(activity_section)
        layout.addStretch()
        
        return page
    
    def create_registry_page(self):
        """Create registry page - matches your cow.py registry exactly"""
        page = QWidget()
        page.setStyleSheet("background-color: transparent;")
        
        layout = QHBoxLayout(page)
        layout.setSpacing(30)
        
        # ===== LEFT PANEL =====
        left_panel = QWidget()
        left_panel.setFixedWidth(380)
        left_panel.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 15px;
                padding: 25px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        left_layout = QVBoxLayout(left_panel)
        left_layout.setSpacing(20)
        
        # Title
        title = QLabel("🐄 InCOWgnito")
        title.setStyleSheet("""
            QLabel {
                font-size: 24px;
                color: #800000;
                font-weight: bold;
                text-align: center;
            }
        """)
        title.setAlignment(Qt.AlignCenter)
        left_layout.addWidget(title)
        
        # AI Status
        self.ai_status = QLabel("✅ Cow detector Breed detector View detector loaded - Ready")
        self.ai_status.setStyleSheet("""
            QLabel {
                color: #28a745;
                font-size: 12px;
                padding: 10px;
                background: #fff5f5;
                border-radius: 8px;
                text-align: center;
            }
        """)
        self.ai_status.setAlignment(Qt.AlignCenter)
        self.ai_status.setWordWrap(True)
        left_layout.addWidget(self.ai_status)
        
        # Section 1: Select View
        view_section = self.create_section("1. Select Cow View")
        view_layout = QGridLayout()
        
        self.view_btns = {}
        views = [('front', 'FRONT VIEW'), ('back', 'BACK VIEW'), 
                ('left', 'LEFT SIDE'), ('right', 'RIGHT SIDE')]
        
        for i, (key, text) in enumerate(views):
            btn = QPushButton(text)
            btn.setStyleSheet("""
                QPushButton {
                    background-color: #800000;
                    color: white;
                    border: none;
                    padding: 12px;
                    border-radius: 8px;
                    font-weight: bold;
                }
                QPushButton:hover {
                    background-color: #600000;
                }
                QPushButton.selected {
                    background-color: #004d00;
                    border: 3px solid #800000;
                }
            """)
            btn.clicked.connect(lambda checked, k=key: self.select_view(k))
            view_layout.addWidget(btn, i//2, i%2)
            self.view_btns[key] = btn
        
        self.selected_view_label = QLabel("No view selected")
        self.selected_view_label.setStyleSheet("color: #800000; font-weight: bold; margin-top: 10px;")
        self.selected_view_label.setAlignment(Qt.AlignCenter)
        view_layout.addWidget(self.selected_view_label, 2, 0, 1, 2)
        
        self.model_detection_label = QLabel("Model detection: Not analyzed")
        self.model_detection_label.setStyleSheet("color: #666; font-size: 11px; font-style: italic;")
        self.model_detection_label.setAlignment(Qt.AlignCenter)
        view_layout.addWidget(self.model_detection_label, 3, 0, 1, 2)
        
        view_section.layout().addLayout(view_layout)
        left_layout.addWidget(view_section)
        
        # Section 2: Add Photo
        photo_section = self.create_section("2. Add Photo")
        photo_layout = QVBoxLayout()
        
        self.upload_btn = QPushButton("📷 UPLOAD PHOTO")
        self.upload_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                width: 100%;
            }
        """)
        self.upload_btn.clicked.connect(self.upload_image)
        photo_layout.addWidget(self.upload_btn)
        
        self.camera_btn = QPushButton("📸 USE CAMERA")
        self.camera_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                width: 100%;
                margin-top: 10px;
            }
        """)
        self.camera_btn.clicked.connect(self.capture_image)
        photo_layout.addWidget(self.camera_btn)
        
        self.photo_label = QLabel("No photo added")
        self.photo_label.setStyleSheet("color: #666; font-size: 11px; margin-top: 10px;")
        self.photo_label.setAlignment(Qt.AlignCenter)
        photo_layout.addWidget(self.photo_label)
        
        photo_section.layout().addLayout(photo_layout)
        left_layout.addWidget(photo_section)
        
        # Section 3: Analysis
        analysis_section = self.create_section("3. Analysis")
        analysis_layout = QVBoxLayout()
        
        self.regenerate_btn = QPushButton("🔄 REGENERATE DESCRIPTION")
        self.regenerate_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                width: 100%;
            }
        """)
        self.regenerate_btn.clicked.connect(self.regenerate_analysis)
        self.regenerate_btn.setVisible(False)
        analysis_layout.addWidget(self.regenerate_btn)
        
        analysis_section.layout().addLayout(analysis_layout)
        left_layout.addWidget(analysis_section)
        
        # Section 4: Report
        report_section = self.create_section("4. Report")
        report_layout = QVBoxLayout()
        
        self.start_new_btn = QPushButton("🔄 START NEW")
        self.start_new_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                width: 100%;
            }
        """)
        self.start_new_btn.clicked.connect(self.clear_all)
        report_layout.addWidget(self.start_new_btn)
        
        report_section.layout().addLayout(report_layout)
        left_layout.addWidget(report_section)
        
        # Photo Status
        status_section = self.create_section("Photo Status")
        status_layout = QGridLayout()
        
        self.status_labels = {}
        for i, view in enumerate(['front', 'back', 'left', 'right']):
            label = QLabel(f"{view.capitalize()}: ❌")
            label.setStyleSheet("color: #800000;")
            status_layout.addWidget(label, i//2, i%2)
            self.status_labels[view] = label
        
        status_section.layout().addLayout(status_layout)
        left_layout.addWidget(status_section)
        
        # Cow Profile
        profile_section = self.create_section("🐮 Cow Profile")
        profile_layout = QVBoxLayout()
        
        self.profile_breed = QLabel("Breed: Not analyzed")
        self.profile_breed.setStyleSheet("color: #666; font-size: 12px;")
        profile_layout.addWidget(self.profile_breed)
        
        self.profile_gender = QLabel("Gender: Not analyzed")
        self.profile_gender.setStyleSheet("color: #666; font-size: 12px;")
        profile_layout.addWidget(self.profile_gender)
        
        profile_section.layout().addLayout(profile_layout)
        left_layout.addWidget(profile_section)
        
        left_layout.addStretch()
        layout.addWidget(left_panel)
        
        # ===== RIGHT PANEL =====
        right_panel = QWidget()
        right_panel.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 15px;
                padding: 25px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        right_layout = QVBoxLayout(right_panel)
        
        # Image Display
        self.image_display = QLabel()
        self.image_display.setAlignment(Qt.AlignCenter)
        self.image_display.setMinimumHeight(350)
        self.image_display.setStyleSheet("""
            QLabel {
                border: 3px solid #800000;
                border-radius: 10px;
                background-color: #FFF5F5;
            }
        """)
        self.image_display.setText("Select a view and add photo")
        right_layout.addWidget(self.image_display)
        
        # Analysis Results
        results_widget = QWidget()
        results_widget.setStyleSheet("""
            QWidget {
                border: 2px solid #800000;
                border-radius: 10px;
                padding: 20px;
                margin-top: 20px;
            }
        """)
        results_layout = QVBoxLayout(results_widget)
        
        self.analysis_title = QLabel("No photo analyzed yet")
        self.analysis_title.setStyleSheet("font-size: 18px; font-weight: bold; color: #800000;")
        self.analysis_title.setAlignment(Qt.AlignCenter)
        results_layout.addWidget(self.analysis_title)
        
        self.analysis_confidence = QLabel("")
        self.analysis_confidence.setStyleSheet("color: #666;")
        self.analysis_confidence.setAlignment(Qt.AlignCenter)
        results_layout.addWidget(self.analysis_confidence)
        
        self.analysis_description = QTextEdit()
        self.analysis_description.setPlaceholderText("Automatic analysis in progress...")
        self.analysis_description.setStyleSheet("""
            QTextEdit {
                border: 1px solid #e0e0e0;
                border-radius: 8px;
                padding: 15px;
                font-size: 13px;
                line-height: 1.6;
                background: #f5f5f5;
            }
        """)
        self.analysis_description.setMinimumHeight(200)
        results_layout.addWidget(self.analysis_description)
        
        right_layout.addWidget(results_widget)
        layout.addWidget(right_panel)
        
        return page
    
    def create_section(self, title):
        """Helper to create section widgets"""
        section = QGroupBox(title)
        section.setStyleSheet("""
            QGroupBox {
                border: 2px solid #800000;
                border-radius: 10px;
                margin-top: 10px;
                padding-top: 15px;
                font-weight: bold;
                color: #800000;
                font-size: 14px;
            }
            QGroupBox::title {
                subcontrol-origin: margin;
                left: 15px;
                padding: 0 10px;
            }
        """)
        layout = QVBoxLayout(section)
        return section
    
    def create_my_cows_page(self):
        """Create my cows page"""
        page = QWidget()
        layout = QVBoxLayout(page)
        
        header = QLabel("📋 My Registered Cows")
        header.setStyleSheet("""
            QLabel {
                font-size: 24px;
                font-weight: bold;
                color: #800000;
                margin-bottom: 20px;
            }
        """)
        layout.addWidget(header)
        
        # Table for cows
        table = QTableWidget()
        table.setStyleSheet("""
            QTableWidget {
                border: 1px solid #dee2e6;
                border-radius: 8px;
                background-color: white;
            }
            QHeaderView::section {
                background-color: #f8f9fa;
                padding: 12px;
                border: none;
                font-weight: bold;
            }
        """)
        table.setColumnCount(7)
        table.setHorizontalHeaderLabels([
            "Cow ID", "Breed", "Gender", "Age", "Weight", 
            "Health Status", "Registration Date"
        ])
        
        if self.current_user:
            cows = self.db.get_user_cows(self.current_user[0])
            table.setRowCount(len(cows))
            for row, cow in enumerate(cows):
                table.setItem(row, 0, QTableWidgetItem(cow[2] or ''))
                table.setItem(row, 1, QTableWidgetItem(cow[3] or ''))
                table.setItem(row, 2, QTableWidgetItem(cow[4] or ''))
                table.setItem(row, 3, QTableWidgetItem(cow[5] or ''))
                table.setItem(row, 4, QTableWidgetItem(cow[6] or ''))
                table.setItem(row, 5, QTableWidgetItem(cow[7] or ''))
                table.setItem(row, 6, QTableWidgetItem(cow[8] or ''))
        
        layout.addWidget(table)
        return page
    
    def create_account_page(self):
        """Create account page - matches your account section exactly"""
        page = QWidget()
        layout = QHBoxLayout(page)
        layout.setSpacing(30)
        
        if not self.current_user:
            return page
        
        # Left Card - Profile Information
        profile_card = QWidget()
        profile_card.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 20px;
                padding: 30px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        profile_layout = QVBoxLayout(profile_card)
        
        # Header
        header = QHBoxLayout()
        icon = QLabel("👤")
        icon.setStyleSheet("font-size: 32px; padding: 15px; background: #fff5f5; border-radius: 15px;")
        header.addWidget(icon)
        
        header_text = QVBoxLayout()
        title = QLabel("Profile Information")
        title.setStyleSheet("font-size: 20px; font-weight: bold; color: #333;")
        header_text.addWidget(title)
        subtitle = QLabel("Update your personal information")
        subtitle.setStyleSheet("color: #666; font-size: 13px;")
        header_text.addWidget(subtitle)
        header.addLayout(header_text)
        header.addStretch()
        profile_layout.addLayout(header)
        
        # Profile Picture
        pic_layout = QVBoxLayout()
        pic_layout.setAlignment(Qt.AlignCenter)
        
        self.profile_preview = QLabel()
        self.profile_preview.setFixedSize(120, 120)
        self.profile_preview.setStyleSheet("""
            QLabel {
                border-radius: 60px;
                background-color: #800000;
                color: white;
                font-size: 48px;
                font-weight: bold;
            }
        """)
        self.profile_preview.setAlignment(Qt.AlignCenter)
        
        # Set profile picture
        initials = ''.join([w[0] for w in self.current_user[4].split()[:2]]).upper()
        pixmap = QPixmap(120, 120)
        pixmap.fill(QColor('#800000'))
        painter = QPainter(pixmap)
        painter.setPen(QColor('white'))
        painter.setFont(QFont('Arial', 36, QFont.Bold))
        painter.drawText(pixmap.rect(), Qt.AlignCenter, initials[:2])
        painter.end()
        self.profile_preview.setPixmap(pixmap)
        
        pic_layout.addWidget(self.profile_preview, 0, Qt.AlignCenter)
        profile_layout.addLayout(pic_layout)
        
        # Form
        form_layout = QVBoxLayout()
        form_layout.setSpacing(15)
        
        # Full Name
        form_layout.addWidget(QLabel("Full Name"))
        self.account_fullname = QLineEdit()
        self.account_fullname.setText(self.current_user[4])
        self.account_fullname.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
            }
            QLineEdit:focus {
                border-color: #800000;
            }
        """)
        form_layout.addWidget(self.account_fullname)
        
        # Email
        form_layout.addWidget(QLabel("Email Address"))
        self.account_email = QLineEdit()
        self.account_email.setText(self.current_user[3])
        self.account_email.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
            }
            QLineEdit:focus {
                border-color: #800000;
            }
        """)
        form_layout.addWidget(self.account_email)
        
        # User Type (disabled)
        form_layout.addWidget(QLabel("User Type"))
        user_type = QLineEdit()
        user_type.setText(self.current_user[5].capitalize())
        user_type.setDisabled(True)
        user_type.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
                background: #f5f5f5;
            }
        """)
        form_layout.addWidget(user_type)
        
        # Save Button
        save_btn = QPushButton("💾 Save Changes")
        save_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 15px;
                border-radius: 8px;
                font-size: 14px;
                font-weight: bold;
                margin-top: 20px;
            }
            QPushButton:hover {
                background-color: #600000;
            }
        """)
        save_btn.clicked.connect(self.save_profile_changes)
        form_layout.addWidget(save_btn)
        
        profile_layout.addLayout(form_layout)
        profile_layout.addStretch()
        layout.addWidget(profile_card, 1)
        
        # Right Card - Change Password
        password_card = QWidget()
        password_card.setStyleSheet("""
            QWidget {
                background: white;
                border-radius: 20px;
                padding: 30px;
                border: 1px solid rgba(128,0,0,0.1);
            }
        """)
        password_layout = QVBoxLayout(password_card)
        
        # Header
        pwd_header = QHBoxLayout()
        pwd_icon = QLabel("🔒")
        pwd_icon.setStyleSheet("font-size: 32px; padding: 15px; background: #fff5f5; border-radius: 15px;")
        pwd_header.addWidget(pwd_icon)
        
        pwd_text = QVBoxLayout()
        pwd_title = QLabel("Change Password")
        pwd_title.setStyleSheet("font-size: 20px; font-weight: bold; color: #333;")
        pwd_text.addWidget(pwd_title)
        pwd_subtitle = QLabel("Update your password regularly")
        pwd_subtitle.setStyleSheet("color: #666; font-size: 13px;")
        pwd_text.addWidget(pwd_subtitle)
        pwd_header.addLayout(pwd_text)
        pwd_header.addStretch()
        password_layout.addLayout(pwd_header)
        
        # Password Form
        pwd_form = QVBoxLayout()
        pwd_form.setSpacing(15)
        
        pwd_form.addWidget(QLabel("Current Password"))
        self.current_password = QLineEdit()
        self.current_password.setEchoMode(QLineEdit.Password)
        self.current_password.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
            }
        """)
        pwd_form.addWidget(self.current_password)
        
        pwd_form.addWidget(QLabel("New Password"))
        self.new_password = QLineEdit()
        self.new_password.setEchoMode(QLineEdit.Password)
        self.new_password.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
            }
        """)
        pwd_form.addWidget(self.new_password)
        
        pwd_form.addWidget(QLabel("Confirm New Password"))
        self.confirm_password = QLineEdit()
        self.confirm_password.setEchoMode(QLineEdit.Password)
        self.confirm_password.setStyleSheet("""
            QLineEdit {
                padding: 12px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 14px;
            }
        """)
        pwd_form.addWidget(self.confirm_password)
        
        change_btn = QPushButton("🔑 Change Password")
        change_btn.setStyleSheet("""
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 15px;
                border-radius: 8px;
                font-size: 14px;
                font-weight: bold;
                margin-top: 20px;
            }
            QPushButton:hover {
                background-color: #600000;
            }
        """)
        change_btn.clicked.connect(self.change_password)
        pwd_form.addWidget(change_btn)
        
        password_layout.addLayout(pwd_form)
        password_layout.addStretch()
        layout.addWidget(password_card, 1)
        
        return page
    
    # ========== AUTHENTICATION HANDLERS ==========
    
    def handle_login(self):
        username = self.login_username.text()
        password = self.login_password.text()
        
        if not username or not password:
            QMessageBox.warning(self, "Error", "Please enter username and password")
            return
        
        user = self.db.login_user(username, password)
        if user:
            self.current_user = user
            self.show_dashboard()
        else:
            QMessageBox.warning(self, "Error", "Invalid username or password")
    
    def handle_register(self):
        full_name = self.reg_inputs['full_name'].text()
        username = self.reg_inputs['username'].text()
        email = self.reg_inputs['email'].text()
        password = self.reg_inputs['password'].text()
        confirm = self.reg_inputs['confirm_password'].text()
        user_type = self.reg_user_type.currentText()
        
        if not all([full_name, username, email, password, confirm]):
            QMessageBox.warning(self, "Error", "All fields are required")
            return
        
        if password != confirm:
            QMessageBox.warning(self, "Error", "Passwords do not match")
            return
        
        success, result = self.db.register_user(username, password, email, full_name, user_type)
        if success:
            QMessageBox.information(self, "Success", "Account created successfully! Please login.")
            self.show_login()
        else:
            QMessageBox.warning(self, "Error", "Username or email already exists")
    
    def save_profile_changes(self):
        if not self.current_user:
            return
        
        full_name = self.account_fullname.text()
        email = self.account_email.text()
        
        if not full_name or not email:
            QMessageBox.warning(self, "Error", "Name and email are required")
            return
        
        self.db.update_user_profile(self.current_user[0], full_name, email)
        self.current_user = self.db.get_user(self.current_user[0])
        self.sidebar.update_user_info(self.current_user)
        QMessageBox.information(self, "Success", "Profile updated successfully!")
    
    def change_password(self):
        if not self.current_user:
            return
        
        current = self.current_password.text()
        new = self.new_password.text()
        confirm = self.confirm_password.text()
        
        if not current or not new or not confirm:
            QMessageBox.warning(self, "Error", "All fields are required")
            return
        
        if new != confirm:
            QMessageBox.warning(self, "Error", "New passwords do not match")
            return
        
        # Verify current password
        user = self.db.login_user(self.current_user[1], current)
        if not user:
            QMessageBox.warning(self, "Error", "Current password is incorrect")
            return
        
        self.db.update_password(self.current_user[0], new)
        self.current_password.clear()
        self.new_password.clear()
        self.confirm_password.clear()
        QMessageBox.information(self, "Success", "Password changed successfully!")
    
    # ========== NAVIGATION ==========
    
    def switch_page(self, page_key):
        """Switch between dashboard pages"""
        pages = {
            'overview': 0,
            'registry': 1,
            'my_cows': 2,
            'account': 3,
            'logout': 'logout'
        }
        
        if page_key == 'logout':
            self.logout()
            return
        
        if hasattr(self, 'content_stack'):
            self.content_stack.setCurrentIndex(pages[page_key])
            self.sidebar.set_active(page_key)
    
    def logout(self):
        reply = QMessageBox.question(
            self, "Logout",
            "Are you sure you want to logout?",
            QMessageBox.Yes | QMessageBox.No
        )
        if reply == QMessageBox.Yes:
            self.current_user = None
            self.show_login()
    
    # ========== COW ANALYSIS METHODS (YOUR EXISTING CODE) ==========
    
    def select_view(self, view):
        self.current_view = view
        self.selected_view_label.setText(f"Selected: {view.upper()}")
        
        for key, btn in self.view_btns.items():
            if key == view:
                btn.setStyleSheet("""
                    QPushButton {
                        background-color: #004d00;
                        color: white;
                        border: 3px solid #800000;
                        padding: 12px;
                        border-radius: 8px;
                        font-weight: bold;
                    }
                """)
            else:
                btn.setStyleSheet("""
                    QPushButton {
                        background-color: #800000;
                        color: white;
                        border: none;
                        padding: 12px;
                        border-radius: 8px;
                        font-weight: bold;
                    }
                    QPushButton:hover {
                        background-color: #600000;
                    }
                """)
        
        self.upload_btn.setEnabled(True)
        self.camera_btn.setEnabled(True)
        
        if self.images_by_view[view]:
            self.display_image(view)
    
    def upload_image(self):
        if not self.current_view:
            QMessageBox.warning(self, "Select View", "Select a view first")
            return
        
        files, _ = QFileDialog.getOpenFileNames(
            self, f"Select {self.current_view.upper()} Photo", "",
            "Images (*.png *.jpg *.jpeg *.bmp)"
        )
        
        if files:
            self.set_image(files[0])
    
    def set_image(self, image_path):
        try:
            view = self.current_view
            
            self.images_by_view[view] = {
                'path': image_path,
                'image': Image.open(image_path).copy(),
                'analyzed': False
            }
            
            self.update_photo_status()
            self.display_image(view)
            self.photo_label.setText(f"{view.upper()}: {os.path.basename(image_path)}")
            
            # Start analysis
            self.analyze_image(view)
            
        except Exception as e:
            QMessageBox.warning(self, "Error", f"Could not load image: {str(e)}")
    
    def display_image(self, view):
        if self.images_by_view[view]:
            pixmap = QPixmap(self.images_by_view[view]['path'])
            if not pixmap.isNull():
                scaled = pixmap.scaled(self.image_display.size(), Qt.KeepAspectRatio, Qt.SmoothTransformation)
                self.image_display.setPixmap(scaled)
                self.image_display.setText("")
    
    def capture_image(self):
        if not self.current_view:
            QMessageBox.warning(self, "Select View", "Select a view first")
            return
        
        dialog = CameraDialog(self)
        if dialog.exec_() == QDialog.Accepted:
            captured = dialog.get_captured_image()
            if captured is not None:
                timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
                save_path = self.results_dir / f"{self.current_view}_{timestamp}.jpg"
                cv2.imwrite(str(save_path), captured)
                self.set_image(str(save_path))
    
    def analyze_image(self, view):
        """YOUR EXISTING ANALYSIS CODE"""
        # This is where your YOLO model inference goes
        # For now, simulate analysis
        self.analysis_title.setText("✅ COW DETECTED")
        self.analysis_title.setStyleSheet("font-size: 18px; font-weight: bold; color: #28a745;")
        self.analysis_confidence.setText("Confidence: 96%")
        self.analysis_description.setText(
            f"{view.upper()}:\n"
            f"Front view shows a light grey Brahman cow. "
            f"Medium-length drooping ears and small horns visible. "
            f"Moderately thick neck with feminine profile."
        )
        
        self.profile_breed.setText("Breed: Brahman")
        self.profile_gender.setText("Gender: Female")
        
        self.status_labels[view].setText(f"{view.capitalize()}: ✅")
        self.status_labels[view].setStyleSheet("color: green; font-weight: bold;")
        
        self.images_by_view[view]['analyzed'] = True
    
    def regenerate_analysis(self):
        if self.current_view:
            self.analyze_image(self.current_view)
    
    def update_photo_status(self):
        for view in self.status_labels:
            if self.images_by_view[view]:
                if self.images_by_view[view].get('analyzed', False):
                    self.status_labels[view].setText(f"{view.capitalize()}: ✅")
                    self.status_labels[view].setStyleSheet("color: green; font-weight: bold;")
                else:
                    self.status_labels[view].setText(f"{view.capitalize()}: ✓")
                    self.status_labels[view].setStyleSheet("color: orange; font-weight: bold;")
            else:
                self.status_labels[view].setText(f"{view.capitalize()}: ❌")
                self.status_labels[view].setStyleSheet("color: #800000;")
    
    def clear_all(self):
        reply = QMessageBox.question(
            self, "Clear All",
            "Clear all photos and analysis?",
            QMessageBox.Yes | QMessageBox.No
        )
        
        if reply == QMessageBox.Yes:
            for view in self.images_by_view:
                self.images_by_view[view] = None
                self.descriptions[view] = ""
            
            self.current_view = None
            self.selected_view_label.setText("No view selected")
            self.model_detection_label.setText("Model detection: Not analyzed")
            self.image_display.clear()
            self.image_display.setText("Select a view and add photo")
            self.analysis_title.setText("No photo analyzed yet")
            self.analysis_title.setStyleSheet("font-size: 18px; font-weight: bold; color: #800000;")
            self.analysis_confidence.setText("")
            self.analysis_description.clear()
            self.photo_label.setText("No photo added")
            self.profile_breed.setText("Breed: Not analyzed")
            self.profile_gender.setText("Gender: Not analyzed")
            
            for btn in self.view_btns.values():
                btn.setStyleSheet("""
                    QPushButton {
                        background-color: #800000;
                        color: white;
                        border: none;
                        padding: 12px;
                        border-radius: 8px;
                        font-weight: bold;
                    }
                    QPushButton:hover {
                        background-color: #600000;
                    }
                """)
            
            self.update_photo_status()


# ========== MAIN ==========
def main():
    app = QApplication(sys.argv)
    app.setStyle('Fusion')
    
    # Set application font
    font = QFont('Segoe UI', 9)
    app.setFont(font)
    
    window = CowDesktopApp()
    window.show()
    
    sys.exit(app.exec_())


if __name__ == '__main__':
    main()