<?php if(!isset($section)) { http_response_code(404); exit; } // part of dashboard.php ?>
<!-- ===== ACCOUNT SETTINGS ===== -->
<div class="page-header">
    <h1 style="color: #651c32;">Account Settings</h1>
    <p>Manage your profile information and security settings</p>
</div>

<?php if($connected): // on phones the bottom menu has no room for these ?>
<div class="account-links">
    <a class="btn btn-secondary" href="dashboard.php?section=history"><i class="fas fa-history"></i> Action history</a>
    <?php if($is_team): ?><a class="btn btn-secondary" href="dashboard.php?section=messages"><i class="fas fa-envelope"></i> Messages to owners</a><?php endif; ?>
</div>
<?php endif; ?>

<div class="account-container">
    <!-- Profile Information Card -->
    <div class="account-card">
        <div class="card-header">
            <i class="fas fa-user-circle"></i>
            <div>
                <h2>Profile Information</h2>
                <p>Update your personal information</p>
            </div>
        </div>

        <div class="profile-picture-large">
            <?php echo avatar($user, 'profile-img-large', 'profilePreview'); ?>

            <form method="POST" enctype="multipart/form-data" id="profilePictureForm">
                <div class="file-input-wrapper">
                    <button type="button" class="btn btn-outline" id="changePhoto">
                        <i class="fas fa-camera"></i> Change Photo
                    </button>
                    <input type="file" id="profilePicture" name="profile_picture" class="file-input" accept="image/*" hidden>
                </div>
            </form>
            <script>
            document.getElementById('changePhoto').onclick = async () => {
                const file = await askPhoto('Profile photo');
                if (!file) return;
                try {
                    const list = new DataTransfer(), input = document.getElementById('profilePicture');
                    list.items.add(await photoFile(await smallPhoto(file), 'profile.jpg'));
                    input.files = list.files;
                    input.form.submit();
                } catch (e) { showNotification('This photo cannot be used. Choose a JPG or PNG photo.', 'error'); }
            };
            </script>
        </div>

        <form method="POST">
            <div class="form-group">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
            </div>
            <?php if($connected) addressFields((string) $user['place_code'], (string) $user['street']); ?>
            <?php if($connected && $user['place'] && !$user['place_code']): ?><p class="note">Your address before: <?php echo h($user['place']); ?></p><?php endif; ?>
            <div class="form-group">
                <label class="form-label">User Type</label>
                <input type="text" class="form-control" value="<?php echo $type_name; ?>" disabled>
            </div>
            <button type="submit" name="update_account" class="btn btn-primary" style="width: 100%;">
                <i class="fas fa-save"></i> Save Changes
            </button>
        </form>
    </div>

    <!-- Password Change Card -->
    <div class="account-card">
        <div class="card-header">
            <i class="fas fa-lock"></i>
            <div>
                <h2>Change Password</h2>
                <p>Update your password regularly</p>
            </div>
        </div>
        <form method="POST">
            <div class="form-group">
                <label class="form-label">Current Password</label>
                <input type="password" class="form-control" name="current_password" required>
            </div>
            <div class="form-group">
                <label class="form-label">New Password</label>
                <input type="password" class="form-control" name="new_password" required minlength="8">
                <small class="why" style="max-width: none;">At least 8 characters, with a capital letter, a small letter, a number and a symbol.</small>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm New Password</label>
                <input type="password" class="form-control" name="confirm_password" required>
            </div>
            <button type="submit" name="change_password" class="btn btn-primary" style="width: 100%;">
                <i class="fas fa-key"></i> Change Password
            </button>
        </form>
    </div>

    <!-- Account Information Card -->
    <div class="account-card full-width">
        <div class="card-header">
            <i class="fas fa-info-circle"></i>
            <div>
                <h2>Account Information</h2>
                <p>Your account details and statistics</p>
            </div>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
            <div>
                <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Member Since</h4>
                <p style="font-size: 1.1rem; font-weight: 600;">
                    <?php echo date('F j, Y', strtotime($user['created_at'] ?? date('Y-m-d'))); ?>
                </p>
            </div>
            <div>
                <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Total Registrations</h4>
                <p style="font-size: 1.1rem; font-weight: 600;"><?php echo $total_cows; ?> cows</p>
            </div>
            <div>
                <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Active Cows</h4>
                <p style="font-size: 1.1rem; font-weight: 600; color: #28a745;">
                    <?php echo $active_cows; ?> active
                </p>
            </div>
            <div>
                <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Last Login</h4>
                <p style="font-size: 1.1rem; font-weight: 600;">
                    <?php echo date('M j, Y', time()); ?>
                </p>
            </div>
        </div>
    </div>
</div>
<a class="btn btn-secondary btn-block" href="logout.php" style="margin-top: 18px;"><i class="fas fa-sign-out-alt"></i> Log out</a>
