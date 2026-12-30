# InCOWgnito operating guide

For the person who runs the **server PC** in the office. Only this PC identifies cows, describes them and reads certificates. Phones and other computers send the photos. A Market Official approves a cow on this PC, or on a phone in the field, after this PC has checked it.

This guide replaces the older `.md` files in this folder (SETUP, TROUBLESHOOTING and the others).

1. [Start and stop](#1-start-and-stop)
2. [What happens automatically](#2-what-happens-automatically)
3. [Approve a cow](#3-approve-a-cow)
4. [API keys](#4-api-keys)
5. [Phones and the app](#5-phones-and-the-app)
6. [Accounts](#6-accounts)
7. [Back up and restore](#7-back-up-and-restore)
8. [Problems and solutions](#8-problems-and-solutions)
9. [Set up a new server PC](#9-set-up-a-new-server-pc)
10. [Messages to owners and action history](#10-messages-to-owners-and-action-history)

---

## 1. Start and stop

**Every morning**

1. Double-click **InCOWgnito** on the desktop.
2. Wait until the window says **Everything is running**. This can take one minute. The website opens by itself.
3. Log in as a Market Official. Make the InCOWgnito window small, but do not close it.

The window shows five parts:

| Part | What it does |
|---|---|
| Database | Keeps the records |
| Website | Opens the pages and the phone app |
| Cow AI | Finds the breed, sex and side, writes the description, finds coat patches and doubles |
| Certificate reader | Reads the certificate with Google Gemini |
| Automatic check | Looks for new cows and gives them to the AI |

If a part closes by itself, the window starts it again.

**Before you turn off the PC:** press **Stop**, or close the window and press **OK**. This lets the database save its files.

**To open it with Windows:** tick **Open by itself when this PC starts** in the window.

If the PC is off, nothing is lost. New cows wait and are checked after the next start.

The XAMPP Control Panel is not needed. If someone started Apache or MySQL there, **Stop** leaves those two on; stop them in XAMPP.

---

## 2. What happens automatically

When someone sends a cow, the server PC does this without any button:

1. Identifies the breed, sex and side in the four photos.
2. Writes the description: coat colour, brands, white marks, large patches and tail. It uses what it measures in the photos. A feature such as horns is written only when it is seen in two or more photos.
3. Finds the coat patches and brands in the left and right photos, and a white mark on the forehead in the front photo. It draws them on the certificate drawing at the same place and with the same shape.
4. Reads the certificate: number, name, address, sex, age and date.
5. Compares the cow with all other cows, to find one that is registered twice.

One cow takes about one minute. If a part fails, it is tried three times: at once, after 2 minutes, and after 10 minutes. The reason is shown on the cow's page. After that, press **Check again**.

The AI can be wrong. A Market Official must always compare the result with the photos and the paper.

**Every photo** first asks: **Use camera** or **Upload a photo**.

**Cow photos are checked before they are sent**, in the app and on the website, also without internet:

- No cow in the photo: it is refused. Add another photo.
- It shows another side: it is refused. The person can go back or try another photo. For the front and back, stand straight in front of or behind the cow, with only one cow in the photo.
- It looks like another cow than the photos already added: it is refused. All four photos must be of one cow. If the first photo was the wrong one, press **Remove all photos** and start again.
- A cow shown on a phone or computer screen can be refused. Use a real photo or upload the picture itself.

---

## 3. Approve a cow

On the server PC, or on a phone in the field that can reach the server. You may also approve a cow that you registered for a farmer. You cannot approve a cow that you own.

The **Approve** button works after the server PC finished its check. If a part fails three times, you can decide without that part. Without a connection you cannot approve. You can still register a cow and give the reference number; it is sent later.

**You are told when a cow is ready.** You do not need to keep looking:

- **App open:** a message with the result appears on any screen. Press **Review**. The number on **Reviews** counts the ready cows.
- **App closed:** the phone shows a notification. If you close the app while a cow is being checked, it normally comes within a few minutes. For other cows Android looks only about every 15 minutes, and a phone that saves battery can wait longer. Press **Allow** when the app asks about notifications. The phone must be able to reach the server.
- **Website:** a message appears at the top of the page, and the list marks each cow **Ready to approve** or **Being checked**.

1. Open **Cows to approve** and choose a cow.
2. Look at the photos, the certificate and the **Server PC check** box.
3. Read the yellow warnings. They appear when the AI sees another breed or sex than what was written.
   **Always check the breed yourself.** The AI often calls a Brahman "Native". Look at the hump, the ears and the loose skin under the neck.
   **Always check that the four photos show the same cow.** The system only sees clearly different coats, for example white and black-and-white. It cannot tell two cows of the same colour apart. If it warns **Are these photos of one cow?**, compare them, then tick that they show the same cow, or press **Needs correction**.
4. Correct the **Breed**, **Gender** and **Description on the certificate** if needed.
5. If the page says **No email or mobile number**, add a contact of the owner. Without it you cannot decide, because nobody could tell the owner.
6. Press **Approve**, **Needs correction** or **Reject**. The last two need a reason. The owner gets the decision and the reason. See part 10.

After approval the certificate shows the description and the coat patches.

- **A missing mark:** the AI can miss a faint brand, and it does not look for brands on a cow with many patches, such as a Holstein. It does not find scars, cowlicks or slit ears. Open the cow in the app, open **Form 53 marks**, draw it, then **Save**. The AI does not read the letters of a brand. Write them in the description, for example "Brand B7".
- **A wrong patch or mark** (a shadow or dirt): open the cow in the app, open **Form 53 marks**, remove the patch, then **Save**.
- **Brand, scar, cowlick, slit ear:** the AI does not find these. Draw them on the same page.

---

### The same cow registered twice

The system looks for doubles in three ways:

| It finds | What happens |
|---|---|
| Two or more photos are the same picture as photos of a registered or waiting cow | Refused. It is not saved. |
| The same certificate number, typed for the same owner | Refused. It is not saved. |
| Only one photo is the same picture | Saved, with the warning **Registered twice?** An official must compare both. |
| The same certificate number with another owner, or found later when the server reads the paper | Saved, with the warning. |
| New photos, but the coat on the left or right side looks the same | Saved, with the warning. |

Rejected cows do not count, so a rejected cow can be registered again. The certificate number compares only the digits.

**A refused registration does not disappear.** In the app it stays on the home page as **was not accepted**, with the reason. Open it to see the registered cow, send it again, or remove it from the phone. On the website the form stays open and shows the reason.

**All rejected registrations in one place:** press **Rejected registrations** under Quick actions on the home page of the app or the Overview of the website. It shows the cows that an official rejected, and those refused because the cow is already registered, with the reason. Officials see all of them, farmers only their own.

**Who is told:** the owner (account and email, or the email that was typed), the official who sent it, and the official in charge of the registered cow. The same message is sent only once a day.

**The typed email was wrong:** open the refused cow on the home page of the app, tap **Correct the owner's email**, then **Save and send**. The reason goes to the new address.

**For a waiting cow,** open it. Both cows are shown next to each other. Press **Reject as a duplicate**, or tick **These are different cows** and approve it.

**For two approved cows,** open **Cows to approve** (in the app: **Reviews**), then **Registered twice?** Open one of them. Both are compared next to each other, and what is different is coloured. Choose:

- **Same cow. Keep** one of the two: keep the one with the right owner, breed and paper. The other one goes to the list of rejected cows, its certificate is no longer valid, and its owner is told.
- **Different cows. Keep both:** write how you know it, for example that the brands are different. The warning goes away.

Tick that you compared the photos and the papers, then **Save the decision**. This works on the server PC, online and in the app. If you own one of the two cows, another official must do it.

The coat check can miss a cow, for example a plain white one or a photo from another angle. Always look at the paper and the cow.

---

## 4. API keys

The system uses **one** outside service: **Google Gemini**, to read certificates. Everything else runs on the server PC and needs no key.

> The certificate photo, with the owner's name and address, is sent to Google to be read. Cow photos are not sent.

### Put in or change the key

1. In the InCOWgnito window press **Gemini key**.
2. Press **Get a key** and sign in with the office's Google account. Press **Create API key** and copy it.
3. Paste it in the window and press **Save**. The window asks Google if the key works, and saves it only when it does.

### Keep the key safe

- Never send the key by chat or email, and never write it in another file.
- The key is in the file `.env` in the project folder. Never send that file or put it in a ZIP or on GitHub. Git already skips it.
- The browser cannot open this file. The `.htaccess` file in the main folder allows only the pages that the website and the app need. **A new page in the main folder must be added to the list in `.htaccess`.**

### If someone saw a key

1. Press **Gemini key**, create a new key and save it.
2. Go to <https://aistudio.google.com/apikey> and delete the old one.

**Do this now for the old keys.** Older files of this project (`ai.py`, `ocr_api.py`, `scan.py`, `list_models.py` and some `.md` files) have old keys written inside, and these files are in Git. Removing the text is not enough, because Git keeps the history. Delete those old keys in Google AI Studio.

### Limits and cost

Google decides how many certificates a key can read each day and what it costs. See the usage and billing pages in Google AI Studio. The system does not read a certificate again after it was read, unless you press **Check again** or the owner sends a new photo.

For the technician: `.env` can also have a second key in `GEMINI_API_KEY_BACKUP`, used when the first reaches its limit, and the model in `GEMINI_MODEL`. Press **Stop**, then **Start** after a change.

---

## 5. Phones and the app

### Install the app on an Android phone

1. Connect the phone to the internet. If the system is not online, use the same Wi-Fi as the server PC.
2. On the server PC open the website and press **Download the app**. Scan the code on that page with the phone.
3. On the phone press **Download the app** and open the file. If the phone asks, allow the browser to install apps.
4. Press **Connect the app**, then **Connect**. This is needed only once.
5. Log in once with internet or Wi-Fi. After that, the app also opens without a connection.

If the page does not open on the phone, allow **Apache HTTP Server** in Windows Firewall for private networks. iPhones use the app in the browser: `http://(server address)/incowgnito/app/`.

### Update the app

Open **Account**, then **App updates**. When nobody is logged in, press the message **New version of the app** on the log-in page.

- **Automatic update on:** the new version is downloaded while the app is open. It is installed about one minute after you close the app. The first time, the phone asks to allow InCOWgnito to install apps. Allow it and go back.
- **The phone does not install it by itself:** many phones (for example TECNO, Infinix and Huawei) stop closed apps to save battery, and Android 11 and older always ask. The app then shows **New version of the app: Install**. Press it once.
- To help these phones: in the phone's settings, open the battery settings of InCOWgnito and choose **Unrestricted** or **No restrictions**.
- **Automatic update off:** the app shows a reminder, once a day, until you press **Update now**.
- The phone must be online. It does not have to be logged in. The download is about 14 MB, and continues where it stopped if the connection breaks.
- Phones with a version older than 26122929 must install this version once from the download page.
- Use only files made by `mobile-app/android/build.py` with the same signing key. Phones refuse other files.

### Camera guide

The app's camera shows **Too far. Move closer** or **Too near. Move back**. Nothing is shown when the distance is good or when no animal is seen. It works without internet and is only a guide: the photo can always be taken.

### Keep the same server address

The address, for example `http://192.168.1.20/incowgnito/`, is at the bottom of the InCOWgnito window. It is also inside every printed QR code. If the Wi-Fi router gives the PC another address, old QR codes stop opening and the app must be connected again (**Change the office server** on the log-in page). Ask your technician to reserve one address for this PC in the router.

Phones outside the office Wi-Fi cannot reach the server. For that, the system must be online with HTTPS. Then also set `SITE_URL` to the real address before printing certificates.

### What the QR code opens

| Who scans it | What opens |
|---|---|
| The owner, logged in | The certificate |
| The owner, not logged in | The check page. **I have an account** asks for the log-in, then opens the certificate |
| The owner, without an account | The check page. **Print the certificate with a PIN** opens the certificate one time |
| Someone else | The check page: registered, verified, status, purpose, and where and when. No name, photos or certificate |
| A Market Official, logged in | The check page with the full name and the photos |

Typing the reference number shows the same as scanning the QR code.

### PIN for an owner without an account

- The PIN prints the certificate **one time**. It stops working when the certificate opens, not when the paper comes out. Prepare the printer first.
- The app makes a PIN for each registration sent with it. For a registration made on the website, or when the PIN was used, forgotten or lost, open the cow and choose **Make a PIN** or **Receipt and PIN**, then **Make new PIN**. Check the ID of the owner first.
- Five wrong tries lock the PIN for 15 minutes. The owner gets an email when the PIN is used, if an email address is given.
- The system cannot stop somebody from copying the paper or a saved PDF. The QR code always shows the current record.

---

## 6. Accounts

Nobody chooses a role at log-in. The system knows it from the account.

- **Farmer / Livestock Owner:** registers on the website or in the app.
- **Market Official:** cannot sign up. Only a Market Official can add another one: open **Accounts** on the website, or **Users** in the app, and press **Add a Market Official**. The first password is a one-time password and is shown once. Give it to the person yourself. At the first log-in they must choose their own. Field Staff use this same role.
- **Forgotten password:** the person presses **Forgot password?** on the log-in page of the website or the app. A link is sent to the email of the account. It works once, for one hour. The page says if no account uses the email, and if the email could not be sent.
- **No access to the email:** the person comes to the office. Check their ID, then press **New password** under **Accounts** on the website, or open the person under **Users** in the app and press **Give a one-time password**. Look at the name and email, tick the box and confirm. The password is shown once and works for 24 hours. When the person logs in with it, they must choose their own password.
- **Wrong account, or pressed by accident:** press **Cancel** under the password, or later in the list of accounts. The person's old password keeps working until they choose a new one, so nothing changes for them.

An official can approve a cow that they registered, but not a cow that they own. If officials own cows, keep at least two officials.

---

### Permanent address and the Cattle map

- Each new account must choose a province, a city or municipality, and a barangay. The house number, street or purok is optional. An official also chooses them when registering a cow for a farmer without an account.
- Older accounts add their address under **Account**. The Home or Overview page reminds them.
- Officials open **Cattle map** in the menu, or **Registry** then **Cattle map** in the app. The map shows **Padre Garcia** only. Choose a barangay to see its cows. A darker colour means more cows.
- The map shows the barangay where the owner lives. It does not show the house or the place of the cow. Cows of owners who live in another town are listed under **Owners outside Padre Garcia**, and cows without a barangay under **Not on the map yet**.
- To use another municipality of Batangas, change `TOWN` and `TOWN_NAME` in `mobile-app/src/screens/CowMap.jsx` and build the app again.
- Farmers cannot open the map or see the address of another owner.

## 7. Back up and restore

**Back up at least once a week**

1. Put a USB drive in the PC.
2. In the InCOWgnito window press **Back up** and choose the USB drive.
3. Wait for **Backup saved**. One ZIP file now has all records, photos and certificates.

The file has private information. Keep it in a locked place. The Gemini key is not in it.

**Restore.** This replaces all present records, so do it only when the records are lost, with a technician if you can:

1. Double-click the backup ZIP and copy `records.sql` to the desktop.
2. Open <http://localhost/phpmyadmin/>, choose **new_thesis_db** on the left, then **Import**.
3. Choose `records.sql` and press **Import** at the bottom.
4. Copy the folder `uploads` from the ZIP into `C:\xampp\htdocs\incowgnito`.

---

## 8. Problems and solutions

| What you see | What to do |
|---|---|
| **The cow AI is not running** or **The certificate reader is not running** | Double-click **InCOWgnito** on the desktop and wait for **Everything is running**. |
| **There is no Gemini API key** | Press **Gemini key** in the InCOWgnito window. See part 4. |
| **Gemini did not accept the API key** | The key is wrong or was deleted. Press **Gemini key** and save a new one. |
| **The Gemini key reached its limit** | Wait and press **Check again** later, or save another key. |
| **Gemini does not know this model** | Google stopped the model. Ask your technician to change `GEMINI_MODEL`. See part 4. |
| **Gemini could not be reached** or **Gemini took too long** | Check the internet, then press **Check again**. |
| **No details could be read on this photo** | The photo is blurry or is not the certificate. Press **Needs correction** and ask for a clear photo. |
| **A PDF must be read by you** | The AI reads photos only. Open the PDF and read it yourself. |
| **This photo is missing** | The photo is not in `uploads\cows` or `uploads\documents`. Ask the owner to send it again. |
| **Looks like the left / front ...** | The photo may be in the wrong place. If a side photo is in the wrong place, its patches are not drawn. |
| **The database is not running** | Double-click **InCOWgnito** on the desktop. |
| **Only the server PC in the office can do this** | You are on another device. **Check again** and **Remove** a double work only on the server PC. |
| **The server PC is still checking this cow** | Wait about one minute. The page shows the result by itself. |
| A phone cannot open the QR code or the server | The phone must be on the same Wi-Fi. If the server address changed, old printed QR codes no longer open. See part 5. |
| No description or patches on the certificate | Keep the AI running for a minute, then reload the page. A cow of one colour has no patches. |
| The window says **Something needs attention** | Press **Stop**, then **Start**. If it stays, restart the PC. If it still stays, call your technician. The reason is in the folder `%LOCALAPPDATA%\InCOWgnito`, one text file for each part. |
| **Another program is using the website address** | Close that program (for example another web server), then press **Stop** and **Start**. |
| **This cow is already registered as ...** | It is a double. See "The same cow registered twice" in part 3. |
| **This looks like another cow** | Use a photo of the same cow, in daylight and without other cows in the photo. If the first photo was wrong, press **Remove all photos**. |
| **The automatic check is not finished** | Wait a minute, then approve. |
| **Emails are not sent yet** | Press **Gmail** in the InCOWgnito window. See part 10. |
| **Gmail did not accept it** | Use the 16-letter App Password, not the normal password. If the Google password was changed, make a new App Password. |
| An owner did not get the email | Ask the owner to look in Spam. Open **Messages to owners** to see if it was sent, and check the address. |

---

## 9. Set up a new server PC

This part is for a technician. Use only **one** server PC at a time.

1. Install **XAMPP** and **Python 3.11**.
2. Copy the project to `C:\xampp\htdocs\incowgnito`, with `uploads` and the four AI files (`detector.pt`, `breed.pt`, `sides.pt`, `Gender.pt`) and `yolov8n-seg.pt`.
3. Install the AI programs. In Command Prompt, inside the project folder:

```
py -3.11 -m venv venv
venv\Scripts\python.exe -m pip install -r requirements.txt
```

4. Start Apache and MySQL. Create an empty database named `new_thesis_db` in phpMyAdmin, then restore your backup (part 7). Then run `C:\xampp\php\php.exe database\migrate.php` once. Run it again after each update of the project files. It keeps all records.
5. Block `.env` in the browser (part 4). The key itself is saved later with the **Gemini key** button.
6. Double-click `start_apis.bat` in the project folder. It opens the InCOWgnito window and puts the icon on the desktop. The first start needs internet, because the description model is downloaded once.

To change the app itself, see `mobile-app/README.md`.

### Password of the database

The records are in the database `new_thesis_db`. Its password is in the `.env` file (`DB_USER` and `DB_PASSWORD`), never in the code.

| Account | For |
| --- | --- |
| `incowgnito` | The website and the app. It opens only the InCOWgnito records |
| `incowgnito_admin` | Your log-in for <http://localhost/phpmyadmin>. It opens all databases on this PC |

- Both have the same password now. To change it: in phpMyAdmin open **User accounts**, change it for the account under all three hosts (`localhost`, `127.0.0.1`, `::1`). For `incowgnito`, also change `DB_PASSWORD` in `.env`, then press **Stop** and **Start**.
- On a new server PC: make the account `incowgnito` in phpMyAdmin with all rights on `new_thesis_db`, then write both lines in `.env`. Without these lines the system uses the standard account of XAMPP.
- The standard account `root` still has no password, because another project on this PC uses it. phpMyAdmin refuses it, but a program on this PC can still use it.
- The old phpMyAdmin settings are in `C:\xampp\phpmyadmin_config_before_2026-12-30.php`.

## 10. Messages to owners and action history

### Set up Gmail (once)

Use a Gmail account of the office, not a personal one. Owners see this address.

1. In that Google account turn on **2-Step Verification**.
2. In the InCOWgnito window press **Gmail**, then **Get a password**. Google makes a 16-letter **App Password**.
3. Write the Gmail address and the App Password in the window and save. The window logs in to Gmail first, and saves only when it works.

Emails that were waiting are sent then. An email that cannot be sent is tried again for 7 days. Never send the App Password by chat. It is in the `.env` file, like the Gemini key. If someone saw it, delete it in the Google account and make a new one.

### How the owner is told

| The owner has | What happens |
|---|---|
| An account | A notification in the app and on the website, and an email |
| No account, but an email address | An email |
| Only a mobile number | An official sends the text or calls |

**The system does not send text messages by itself.** That needs a paid service. Open **Messages to owners**, send the ready text from your phone or call the owner, then press **Mark as told**.

**The owner did not get the email:** open **Messages to owners**. **Sent** means that Gmail took the email. The owner should then look in **Spam** and **All Mail**, search for "InCOWgnito", and press **Report not spam**. The decision is always in the owner's account too, under **Notifications**.

**Messages between farmers:** farmers open **Messages** from Home, the Marketplace or Account in the app, or from the website menu. There is one conversation for each person. It has the marketplace chat and the ownership transfers between the two. New messages show as a number. While the app is closed, the phone shows a notification, which can take 15 minutes or more. No email is sent for a chat message.

**The cow is already registered:** the owner gets the reason, and the official in charge is told.

### Trends and charts

For Market Officials: press **Trends and charts** under Quick actions, or in the website menu under Office work. Choose 7 days, 30 days or 12 months. The page shows the registrations received, approved, rejected and refused, the total of registered cattle over time, the average time to decide, and the cattle by status, breed, gender, purpose and barangay. Point at a chart or tap it to read one day.

### Active and inactive cows

A cow becomes **Active** when an official approves it, and stays active for **one year**. Within that year the owner must press **Still active**, on the page of the cow in the app or in **My Cows** on the website. This starts a new year from that day. The owner gets a reminder 30 days before. If nobody presses it, the cow becomes **Inactive** by itself, and the owner is told.

**The owner has no account:** a Market Official opens the cow in the app and presses **Still active** or **Active** for them.

The owner can also mark a cow as inactive, for example when it died or left the municipality, and can make it active again. An approved cow cannot be deleted by its owner. An inactive cow is still registered and is counted in the total. Its certificate says Inactive. It cannot be sold or transferred, and a listing of it is closed.

### Action history

**Action history** shows the decisions on registrations: **Approved**, **Rejected** or **Sent back for correction**, with the cow, the date, the reason and who decided. Officials see all decisions and can search by cow, owner, official or date. Farmers see the decisions on their own cows.

Other actions, such as log-ins, registrations and transfers, are not shown. The system still keeps them in the database table `action_log`, in case the office needs to check something.

Nobody can change or delete these lines in the system. For decisions before 29 December 2026, only the last one of each cow is there.

---

## Online address (Tailscale)

- Address: <https://incowgnitov2.tail692dfc.ts.net/incowgnito/>. It works on any internet connection while the server PC is on, awake and online, and InCOWgnito is running.
- It comes back by itself after a restart. Do not log out of Tailscale and do not rename the PC in Tailscale, because the printed QR codes use this address.
- To take the website offline: open PowerShell and run `tailscale funnel --https=443 off`.
- If the address ever changes, change `PUBLIC_URL` in the `.htaccess` file.
- The approval on the server PC still uses <http://localhost/incowgnito/>. The AI pages do not open through the online address.
