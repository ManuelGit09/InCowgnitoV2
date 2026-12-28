# auth_system.py
import sys
import json
import hashlib
import sqlite3
from datetime import datetime
from PyQt5.QtWidgets import (QDialog, QVBoxLayout, QHBoxLayout, QLabel, 
                           QPushButton, QLineEdit, QMessageBox, QWidget,
                           QGridLayout, QGroupBox, QCheckBox, QApplication)
from PyQt5.QtCore import Qt, pyqtSignal, QTimer
from PyQt5.QtGui import QFont, QIcon

class DatabaseManager:
    """Handles all database operations for user authentication"""
    
    def __init__(self, db_path="users.db"):
        self.db_path = db_path
        self.init_database()
    
    def init_database(self):
        """Initialize database with users table"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # Create users table
            cursor.execute('''
                CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT UNIQUE NOT NULL,
                    password_hash TEXT NOT NULL,
                    email TEXT,
                    full_name TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    last_login TIMESTAMP,
                    is_active INTEGER DEFAULT 1
                )
            ''')
            
            # Create login_attempts table for security
            cursor.execute('''
                CREATE TABLE IF NOT EXISTS login_attempts (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT NOT NULL,
                    attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    ip_address TEXT,
                    success INTEGER DEFAULT 0
                )
            ''')
            
            conn.commit()
            conn.close()
            
            # Create default admin user if none exists
            self.create_default_admin()
            
        except Exception as e:
            print(f"Database initialization error: {e}")
    
    def create_default_admin(self):
        """Create default admin user if no users exist"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            cursor.execute("SELECT COUNT(*) FROM users")
            count = cursor.fetchone()[0]
            
            if count == 0:
                # Create default admin user (username: admin, password: admin123)
                default_password = self.hash_password("admin123")
                cursor.execute('''
                    INSERT INTO users (username, password_hash, email, full_name)
                    VALUES (?, ?, ?, ?)
                ''', ('admin', default_password, 'admin@incowgnito.com', 'System Administrator'))
                
                conn.commit()
                print("Default admin user created: admin/admin123")
            
            conn.close()
        except Exception as e:
            print(f"Error creating default admin: {e}")
    
    @staticmethod
    def hash_password(password):
        """Hash password using SHA-256 with salt"""
        salt = "incowgnito_salt_2024"
        return hashlib.sha256((password + salt).encode()).hexdigest()
    
    def register_user(self, username, password, email="", full_name=""):
        """Register a new user"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # Check if username already exists
            cursor.execute("SELECT username FROM users WHERE username = ?", (username,))
            if cursor.fetchone():
                conn.close()
                return False, "Username already exists"
            
            # Hash password and insert new user
            password_hash = self.hash_password(password)
            cursor.execute('''
                INSERT INTO users (username, password_hash, email, full_name)
                VALUES (?, ?, ?, ?)
            ''', (username, password_hash, email, full_name))
            
            conn.commit()
            conn.close()
            return True, "Registration successful"
            
        except Exception as e:
            return False, f"Registration error: {str(e)}"
    
    def authenticate_user(self, username, password):
        """Authenticate user credentials"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            # Get user data
            cursor.execute('''
                SELECT id, username, password_hash, full_name, is_active 
                FROM users WHERE username = ?
            ''', (username,))
            
            user = cursor.fetchone()
            
            if not user:
                conn.close()
                return False, "Invalid username or password"
            
            user_id, db_username, db_password_hash, full_name, is_active = user
            
            # Check if account is active
            if not is_active:
                conn.close()
                return False, "Account is deactivated"
            
            # Verify password
            password_hash = self.hash_password(password)
            if password_hash != db_password_hash:
                conn.close()
                return False, "Invalid username or password"
            
            # Update last login time
            cursor.execute('''
                UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?
            ''', (user_id,))
            
            conn.commit()
            conn.close()
            
            # Return user info
            user_info = {
                'id': user_id,
                'username': db_username,
                'full_name': full_name,
                'is_active': bool(is_active)
            }
            
            return True, user_info
            
        except Exception as e:
            return False, f"Authentication error: {str(e)}"
    
    def get_user_info(self, username):
        """Get user information"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            cursor.execute('''
                SELECT id, username, email, full_name, created_at, last_login
                FROM users WHERE username = ?
            ''', (username,))
            
            user = cursor.fetchone()
            conn.close()
            
            if user:
                return {
                    'id': user[0],
                    'username': user[1],
                    'email': user[2],
                    'full_name': user[3],
                    'created_at': user[4],
                    'last_login': user[5]
                }
            return None
            
        except Exception as e:
            print(f"Error getting user info: {e}")
            return None
    
    def update_user_profile(self, username, email=None, full_name=None, new_password=None):
        """Update user profile information"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            updates = []
            params = []
            
            if email is not None:
                updates.append("email = ?")
                params.append(email)
            
            if full_name is not None:
                updates.append("full_name = ?")
                params.append(full_name)
            
            if new_password is not None:
                password_hash = self.hash_password(new_password)
                updates.append("password_hash = ?")
                params.append(password_hash)
            
            if updates:
                params.append(username)
                query = f"UPDATE users SET {', '.join(updates)} WHERE username = ?"
                cursor.execute(query, params)
                conn.commit()
            
            conn.close()
            return True, "Profile updated successfully"
            
        except Exception as e:
            return False, f"Update error: {str(e)}"
    
    def record_login_attempt(self, username, ip_address="", success=False):
        """Record login attempt for security monitoring"""
        try:
            conn = sqlite3.connect(self.db_path)
            cursor = conn.cursor()
            
            cursor.execute('''
                INSERT INTO login_attempts (username, ip_address, success)
                VALUES (?, ?, ?)
            ''', (username, ip_address, 1 if success else 0))
            
            conn.commit()
            conn.close()
            
        except Exception as e:
            print(f"Error recording login attempt: {e}")


class LoginDialog(QDialog):
    """Login Dialog Window"""
    
    login_successful = pyqtSignal(dict)  # Emits user info on successful login
    
    def __init__(self, parent=None):
        super().__init__(parent)
        self.db_manager = DatabaseManager()
        self.init_ui()
        
    def init_ui(self):
        self.setWindowTitle("InCOWgnito - Login")
        self.setFixedSize(400, 450)
        self.setWindowFlags(Qt.Dialog | Qt.CustomizeWindowHint | Qt.WindowTitleHint)
        
        # Apply styling
        self.setStyleSheet("""
            QDialog {
                background-color: white;
            }
            QLabel {
                color: #800000;
                font-weight: bold;
                font-size: 12px;
            }
            QLineEdit {
                border: 2px solid #800000;
                border-radius: 5px;
                padding: 8px;
                font-size: 13px;
                background-color: white;
            }
            QLineEdit:focus {
                border: 2px solid #A00000;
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
            }
            QPushButton:hover {
                background-color: #A00000;
            }
            QPushButton:pressed {
                background-color: #600000;
            }
            QPushButton#registerBtn {
                background-color: #004d00;
            }
            QPushButton#registerBtn:hover {
                background-color: #006600;
            }
            QCheckBox {
                color: #666666;
                font-size: 11px;
            }
            QGroupBox {
                border: 1px solid #800000;
                border-radius: 8px;
                margin-top: 10px;
                padding-top: 10px;
                font-weight: bold;
                color: #800000;
                font-size: 14px;
                background-color: white;
            }
        """)
        
        layout = QVBoxLayout(self)
        layout.setSpacing(15)
        layout.setContentsMargins(30, 30, 30, 30)
        
        # Title
        title_label = QLabel("🔐 InCOWgnito Authentication")
        title_label.setAlignment(Qt.AlignCenter)
        title_label.setStyleSheet("font-size: 18pt; color: #800000; font-weight: bold;")
        layout.addWidget(title_label)
        
        # Welcome text
        welcome_label = QLabel("Welcome to the Cow Identification System")
        welcome_label.setAlignment(Qt.AlignCenter)
        welcome_label.setStyleSheet("color: #666666; font-size: 11px;")
        layout.addWidget(welcome_label)
        
        layout.addSpacing(20)
        
        # Login Form Group
        form_group = QGroupBox("Login to Your Account")
        form_layout = QVBoxLayout(form_group)
        form_layout.setSpacing(10)
        
        # Username field
        username_layout = QHBoxLayout()
        username_label = QLabel("Username:")
        self.username_input = QLineEdit()
        self.username_input.setPlaceholderText("Enter your username")
        username_layout.addWidget(username_label)
        username_layout.addWidget(self.username_input, 1)
        form_layout.addLayout(username_layout)
        
        # Password field
        password_layout = QHBoxLayout()
        password_label = QLabel("Password:")
        self.password_input = QLineEdit()
        self.password_input.setPlaceholderText("Enter your password")
        self.password_input.setEchoMode(QLineEdit.Password)
        password_layout.addWidget(password_label)
        password_layout.addWidget(self.password_input, 1)
        form_layout.addLayout(password_layout)
        
        # Remember me checkbox
        self.remember_check = QCheckBox("Remember me")
        form_layout.addWidget(self.remember_check)
        
        form_group.setLayout(form_layout)
        layout.addWidget(form_group)
        
        layout.addSpacing(10)
        
        # Login button
        self.login_btn = QPushButton("LOGIN")
        self.login_btn.clicked.connect(self.attempt_login)
        layout.addWidget(self.login_btn)
        
        # Register button
        self.register_btn = QPushButton("CREATE NEW ACCOUNT")
        self.register_btn.setObjectName("registerBtn")
        self.register_btn.clicked.connect(self.open_register)
        layout.addWidget(self.register_btn)
        
        # Status label
        self.status_label = QLabel("")
        self.status_label.setAlignment(Qt.AlignCenter)
        self.status_label.setStyleSheet("color: #666666; font-size: 11px; font-style: italic;")
        layout.addWidget(self.status_label)
        
        # Footer
        footer_label = QLabel("© 2024 InCOWgnito Cow Identification System")
        footer_label.setAlignment(Qt.AlignCenter)
        footer_label.setStyleSheet("color: #999999; font-size: 9px; margin-top: 20px;")
        layout.addWidget(footer_label)
        
        # Set focus to username field
        self.username_input.setFocus()
        
        # Connect Enter key to login
        self.username_input.returnPressed.connect(self.attempt_login)
        self.password_input.returnPressed.connect(self.attempt_login)
        
        # Load saved credentials if "Remember me" was checked previously
        self.load_saved_credentials()
    
    def load_saved_credentials(self):
        """Load saved credentials from settings"""
        try:
            import os
            settings_file = "user_settings.json"
            if os.path.exists(settings_file):
                with open(settings_file, 'r') as f:
                    settings = json.load(f)
                    if settings.get('remember_me'):
                        self.username_input.setText(settings.get('username', ''))
                        self.password_input.setText(settings.get('password', ''))
                        self.remember_check.setChecked(True)
        except:
            pass
    
    def save_credentials(self):
        """Save credentials if 'Remember me' is checked"""
        if self.remember_check.isChecked():
            try:
                settings = {
                    'username': self.username_input.text(),
                    'password': self.password_input.text(),
                    'remember_me': True
                }
                with open('user_settings.json', 'w') as f:
                    json.dump(settings, f)
            except:
                pass
        else:
            # Clear saved credentials
            try:
                import os
                if os.path.exists('user_settings.json'):
                    os.remove('user_settings.json')
            except:
                pass
    
    def attempt_login(self):
        """Attempt to login with provided credentials"""
        username = self.username_input.text().strip()
        password = self.password_input.text()
        
        if not username or not password:
            self.show_message("Please enter both username and password", "error")
            return
        
        # Show loading state
        self.login_btn.setText("Authenticating...")
        self.login_btn.setEnabled(False)
        QApplication.processEvents()
        
        # Authenticate user
        success, result = self.db_manager.authenticate_user(username, password)
        
        if success:
            # Record successful login attempt
            self.db_manager.record_login_attempt(username, success=True)
            
            # Save credentials if "Remember me" is checked
            self.save_credentials()
            
            # Show success message
            self.show_message(f"Welcome, {result['full_name'] or result['username']}!", "success")
            
            # Delay a bit to show success message
            QTimer.singleShot(500, lambda: self.finalize_login(result))
            
        else:
            # Record failed login attempt
            self.db_manager.record_login_attempt(username, success=False)
            
            # Show error message
            self.show_message(result, "error")
            
            # Reset button
            self.login_btn.setText("LOGIN")
            self.login_btn.setEnabled(True)
    
    def finalize_login(self, user_info):
        """Finalize the login process"""
        self.login_successful.emit(user_info)
        self.accept()
    
    def open_register(self):
        """Open registration dialog"""
        register_dialog = RegisterDialog(self)
        if register_dialog.exec_() == QDialog.Accepted:
            # Registration successful, auto-fill username
            self.username_input.setText(register_dialog.get_username())
            self.password_input.setText("")
            self.password_input.setFocus()
    
    def show_message(self, message, msg_type="info"):
        """Show status message"""
        if msg_type == "error":
            self.status_label.setStyleSheet("color: #CC0000; font-weight: bold;")
        elif msg_type == "success":
            self.status_label.setStyleSheet("color: #009900; font-weight: bold;")
        else:
            self.status_label.setStyleSheet("color: #666666;")
        
        self.status_label.setText(message)


class RegisterDialog(QDialog):
    """Registration Dialog Window"""
    
    def __init__(self, parent=None):
        super().__init__(parent)
        self.db_manager = DatabaseManager()
        self.init_ui()
        
    def init_ui(self):
        self.setWindowTitle("Create New Account")
        self.setFixedSize(450, 500)
        
        # Apply styling
        self.setStyleSheet("""
            QDialog {
                background-color: white;
            }
            QLabel {
                color: #800000;
                font-weight: bold;
                font-size: 12px;
            }
            QLineEdit {
                border: 2px solid #800000;
                border-radius: 5px;
                padding: 8px;
                font-size: 13px;
                background-color: white;
            }
            QLineEdit:focus {
                border: 2px solid #A00000;
            }
            QPushButton {
                background-color: #004d00;
                color: white;
                border: none;
                padding: 12px;
                border-radius: 8px;
                font-weight: bold;
                font-size: 14px;
                min-width: 120px;
            }
            QPushButton:hover {
                background-color: #006600;
            }
            QPushButton:pressed {
                background-color: #003300;
            }
            QPushButton#backBtn {
                background-color: #800000;
            }
            QPushButton#backBtn:hover {
                background-color: #A00000;
            }
        """)
        
        layout = QVBoxLayout(self)
        layout.setSpacing(15)
        layout.setContentsMargins(30, 30, 30, 30)
        
        # Title
        title_label = QLabel("📝 Create New Account")
        title_label.setAlignment(Qt.AlignCenter)
        title_label.setStyleSheet("font-size: 18pt; color: #004d00; font-weight: bold;")
        layout.addWidget(title_label)
        
        # Instructions
        instructions = QLabel("Fill in the form below to create your account")
        instructions.setAlignment(Qt.AlignCenter)
        instructions.setStyleSheet("color: #666666; font-size: 11px;")
        layout.addWidget(instructions)
        
        layout.addSpacing(20)
        
        # Registration Form
        form_layout = QGridLayout()
        form_layout.setSpacing(10)
        
        # Full Name
        form_layout.addWidget(QLabel("Full Name:"), 0, 0)
        self.fullname_input = QLineEdit()
        self.fullname_input.setPlaceholderText("John Doe")
        form_layout.addWidget(self.fullname_input, 0, 1)
        
        # Username
        form_layout.addWidget(QLabel("Username:"), 1, 0)
        self.username_input = QLineEdit()
        self.username_input.setPlaceholderText("johndoe")
        form_layout.addWidget(self.username_input, 1, 1)
        
        # Email
        form_layout.addWidget(QLabel("Email:"), 2, 0)
        self.email_input = QLineEdit()
        self.email_input.setPlaceholderText("john@example.com")
        form_layout.addWidget(self.email_input, 2, 1)
        
        # Password
        form_layout.addWidget(QLabel("Password:"), 3, 0)
        self.password_input = QLineEdit()
        self.password_input.setPlaceholderText("Minimum 6 characters")
        self.password_input.setEchoMode(QLineEdit.Password)
        form_layout.addWidget(self.password_input, 3, 1)
        
        # Confirm Password
        form_layout.addWidget(QLabel("Confirm Password:"), 4, 0)
        self.confirm_password_input = QLineEdit()
        self.confirm_password_input.setPlaceholderText("Re-enter your password")
        self.confirm_password_input.setEchoMode(QLineEdit.Password)
        form_layout.addWidget(self.confirm_password_input, 4, 1)
        
        # Password requirements
        requirements = QLabel("Password must be at least 6 characters long")
        requirements.setStyleSheet("color: #666666; font-size: 10px; font-style: italic;")
        form_layout.addWidget(requirements, 5, 0, 1, 2)
        
        layout.addLayout(form_layout)
        
        layout.addSpacing(20)
        
        # Status label
        self.status_label = QLabel("")
        self.status_label.setAlignment(Qt.AlignCenter)
        self.status_label.setStyleSheet("color: #666666; font-size: 11px;")
        layout.addWidget(self.status_label)
        
        # Buttons
        button_layout = QHBoxLayout()
        
        self.back_btn = QPushButton("← BACK")
        self.back_btn.setObjectName("backBtn")
        self.back_btn.clicked.connect(self.reject)
        button_layout.addWidget(self.back_btn)
        
        button_layout.addStretch()
        
        self.register_btn = QPushButton("CREATE ACCOUNT")
        self.register_btn.clicked.connect(self.attempt_register)
        button_layout.addWidget(self.register_btn)
        
        layout.addLayout(button_layout)
        
        # Connect Enter key to register
        self.confirm_password_input.returnPressed.connect(self.attempt_register)
    
    def get_username(self):
        """Get the entered username"""
        return self.username_input.text().strip()
    
    def attempt_register(self):
        """Attempt to register new user"""
        # Get form data
        fullname = self.fullname_input.text().strip()
        username = self.username_input.text().strip()
        email = self.email_input.text().strip()
        password = self.password_input.text()
        confirm_password = self.confirm_password_input.text()
        
        # Validate inputs
        if not all([fullname, username, password, confirm_password]):
            self.show_message("Please fill in all required fields", "error")
            return
        
        if len(password) < 6:
            self.show_message("Password must be at least 6 characters", "error")
            return
        
        if password != confirm_password:
            self.show_message("Passwords do not match", "error")
            return
        
        # Check username format
        if not username.isalnum():
            self.show_message("Username can only contain letters and numbers", "error")
            return
        
        # Show loading state
        self.register_btn.setText("Creating Account...")
        self.register_btn.setEnabled(False)
        QApplication.processEvents()
        
        # Register user
        success, message = self.db_manager.register_user(
            username, password, email, fullname
        )
        
        if success:
            self.show_message("Account created successfully!", "success")
            QTimer.singleShot(1000, self.accept)
        else:
            self.show_message(message, "error")
            self.register_btn.setText("CREATE ACCOUNT")
            self.register_btn.setEnabled(True)
    
    def show_message(self, message, msg_type="info"):
        """Show status message"""
        if msg_type == "error":
            self.status_label.setStyleSheet("color: #CC0000; font-weight: bold;")
        elif msg_type == "success":
            self.status_label.setStyleSheet("color: #009900; font-weight: bold;")
        else:
            self.status_label.setStyleSheet("color: #666666;")
        
        self.status_label.setText(message)


class UserProfileDialog(QDialog):
    """User Profile Dialog"""
    
    def __init__(self, user_info, parent=None):
        super().__init__(parent)
        self.user_info = user_info
        self.db_manager = DatabaseManager()
        self.init_ui()
        
    def init_ui(self):
        self.setWindowTitle("My Profile")
        self.setFixedSize(400, 350)
        
        self.setStyleSheet("""
            QDialog {
                background-color: white;
            }
            QLabel {
                color: #800000;
                font-weight: bold;
                font-size: 12px;
            }
            QLineEdit {
                border: 1px solid #ccc;
                border-radius: 5px;
                padding: 8px;
                font-size: 13px;
                background-color: #f9f9f9;
            }
            QPushButton {
                background-color: #800000;
                color: white;
                border: none;
                padding: 8px;
                border-radius: 5px;
                font-weight: bold;
                font-size: 12px;
                min-width: 100px;
            }
            QPushButton:hover {
                background-color: #A00000;
            }
        """)
        
        layout = QVBoxLayout(self)
        layout.setSpacing(15)
        layout.setContentsMargins(25, 25, 25, 25)
        
        # Title
        title_label = QLabel("👤 User Profile")
        title_label.setAlignment(Qt.AlignCenter)
        title_label.setStyleSheet("font-size: 16pt; color: #800000; font-weight: bold;")
        layout.addWidget(title_label)
        
        # User info
        info_group = QGroupBox("Account Information")
        info_layout = QVBoxLayout(info_group)
        
        # Username (read-only)
        username_layout = QHBoxLayout()
        username_layout.addWidget(QLabel("Username:"))
        self.username_label = QLabel(self.user_info['username'])
        self.username_label.setStyleSheet("color: #333; font-weight: normal;")
        username_layout.addWidget(self.username_label)
        username_layout.addStretch()
        info_layout.addLayout(username_layout)
        
        # Full Name
        fullname_layout = QHBoxLayout()
        fullname_layout.addWidget(QLabel("Full Name:"))
        self.fullname_input = QLineEdit(self.user_info.get('full_name', ''))
        fullname_layout.addWidget(self.fullname_input, 1)
        info_layout.addLayout(fullname_layout)
        
        # Email
        email_layout = QHBoxLayout()
        email_layout.addWidget(QLabel("Email:"))
        self.email_input = QLineEdit(self.user_info.get('email', ''))
        email_layout.addWidget(self.email_input, 1)
        info_layout.addLayout(email_layout)
        
        info_group.setLayout(info_layout)
        layout.addWidget(info_group)
        
        # Change Password Group
        pass_group = QGroupBox("Change Password (Optional)")
        pass_layout = QVBoxLayout(pass_group)
        
        # New Password
        new_pass_layout = QHBoxLayout()
        new_pass_layout.addWidget(QLabel("New Password:"))
        self.new_pass_input = QLineEdit()
        self.new_pass_input.setPlaceholderText("Leave empty to keep current")
        self.new_pass_input.setEchoMode(QLineEdit.Password)
        new_pass_layout.addWidget(self.new_pass_input, 1)
        pass_layout.addLayout(new_pass_layout)
        
        # Confirm Password
        confirm_pass_layout = QHBoxLayout()
        confirm_pass_layout.addWidget(QLabel("Confirm:"))
        self.confirm_pass_input = QLineEdit()
        self.confirm_pass_input.setEchoMode(QLineEdit.Password)
        confirm_pass_layout.addWidget(self.confirm_pass_input, 1)
        pass_layout.addLayout(confirm_pass_layout)
        
        pass_group.setLayout(pass_layout)
        layout.addWidget(pass_group)
        
        # Status label
        self.status_label = QLabel("")
        self.status_label.setAlignment(Qt.AlignCenter)
        self.status_label.setStyleSheet("color: #666666; font-size: 11px;")
        layout.addWidget(self.status_label)
        
        # Buttons
        button_layout = QHBoxLayout()
        button_layout.addStretch()
        
        self.cancel_btn = QPushButton("CANCEL")
        self.cancel_btn.clicked.connect(self.reject)
        button_layout.addWidget(self.cancel_btn)
        
        self.save_btn = QPushButton("SAVE CHANGES")
        self.save_btn.clicked.connect(self.save_profile)
        button_layout.addWidget(self.save_btn)
        
        layout.addLayout(button_layout)
    
    def save_profile(self):
        """Save profile changes"""
        new_password = self.new_pass_input.text().strip()
        confirm_password = self.confirm_pass_input.text().strip()
        
        # Validate password if changed
        if new_password:
            if len(new_password) < 6:
                self.show_message("Password must be at least 6 characters", "error")
                return
            
            if new_password != confirm_password:
                self.show_message("Passwords do not match", "error")
                return
        
        # Update profile
        success, message = self.db_manager.update_user_profile(
            username=self.user_info['username'],
            email=self.email_input.text().strip() or None,
            full_name=self.fullname_input.text().strip() or None,
            new_password=new_password if new_password else None
        )
        
        if success:
            self.show_message("Profile updated successfully!", "success")
            QTimer.singleShot(1000, self.accept)
        else:
            self.show_message(message, "error")
    
    def show_message(self, message, msg_type="info"):
        """Show status message"""
        if msg_type == "error":
            self.status_label.setStyleSheet("color: #CC0000; font-weight: bold;")
        elif msg_type == "success":
            self.status_label.setStyleSheet("color: #009900; font-weight: bold;")
        else:
            self.status_label.setStyleSheet("color: #666666;")
        
        self.status_label.setText(message)


class AuthManager:
    """Main authentication manager"""
    
    def __init__(self):
        self.current_user = None
        self.db_manager = DatabaseManager()
    
    def get_current_user(self):
        """Get current user info"""
        return self.current_user
    
    def is_authenticated(self):
        """Check if user is authenticated"""
        return self.current_user is not None


# For testing the auth system independently
if __name__ == "__main__":
    app = QApplication(sys.argv)
    
    def test_login():
        auth = AuthManager()
        # Create login dialog directly
        login_dialog = LoginDialog()
        if login_dialog.exec_() == QDialog.Accepted:
            print("Login successful")
            # In real usage, the signal would be handled
        else:
            print("Login cancelled")
        
        app.quit()
    
    QTimer.singleShot(100, test_login)
    sys.exit(app.exec_())