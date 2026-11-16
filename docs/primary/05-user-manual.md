# 5. User manual

Archie Learn Primary is extra reading and maths practice. This version is a **Grade 3 pilot in English**.
It does not replace a teacher, and it cannot tell whether a child has a learning difficulty.

---

## For parents and guardians

### Getting an account
1. Open the app and choose **I am a grown-up**, then **Ask for an account**.
2. Fill in the form. Please do not put your child's full name in it.
3. A person checks every request before an account is switched on. You will be told when you can sign in.

### Adding your child
1. Sign in and choose **Add a child**.
2. Type a **first name or nickname** (letters only). Do not use a surname.
3. Choose the grade. Only Grade 3 has lessons in this pilot.
4. Choose a picture. The app never uses photos.
5. You may set a 4-number **PIN**. It stops a brother or sister opening the wrong profile by mistake. It is not strong security.
6. Read the permission notice and tick both boxes. Without them the profile is not created.

### Letting your child learn
1. Open your child's page and choose **Start learning on this device**.
2. You are signed out of the grown-up area, and the device opens on your child's lessons.
3. Your child stays signed in on that device for 30 days, or until you sign them out.

### What your child sees
- A short list of Reading and Maths lessons. Each takes about 8 to 12 minutes.
- Each lesson explains one idea, shows an example, then asks a few questions.
- A wrong answer brings a clue and another try. After three tries the answer is explained and the lesson moves on.
- **Take a break** saves the place. There are no timers, points, streaks or league tables.
- **How I like to read** lets your child change the size of the words, the spacing, the letter shape, the colours, and
  how much is on the screen. These are comfort choices. None of them treats or cures anything.

### Reading help — your choice
On your child's page, open **Reading help and profile settings**:

| Setting | What it does | When to use it |
|---|---|---|
| Read instructions and questions aloud | The device's own voice reads instructions when your child taps the button | On by default. The words are always on the screen too |
| Also read the answer choices in sounding-out lessons | Speaks the words your child is meant to read | **Off by default**, because hearing the word does the reading for them. Turn it on if your child cannot take part otherwise |
| Also read stories aloud | Reads the story | Off by default. Turn it on to practise understanding by listening |

Some phones and tablets have no voice. The buttons then do not appear and everything still works.

### Seeing what was practised
Your child's page shows each lesson, what it practises, and whether it is not started, started, finished, or
"finished — more practice may help". It also shows how many practice questions were right on the first try and how many clues
were opened. Open **Ways you can help** for ideas you can use at home.

The app does not measure time, and it never compares your child with other children.

### If something stays hard
One tricky lesson means very little. If the same skill is still hard after a few weeks of regular, calm practice, talk to your
child's teacher and share what you see at home. If you do not speak English at home, your child may know the idea but not
yet the English words — that is a language step, not a sign of low ability. The app cannot tell you why something is hard.
Only a qualified professional can assess a child.

### Without internet
- Tap **Save all lessons on this device** once while you have a connection (about 70 KB for all eight lessons).
- After that the app opens and the lessons work with no internet.
- Answers are kept on the device and sent when the connection returns. The screen says how many are waiting.
- The grown-up area always needs internet.
- If the phone's storage is cleared, or the browser removes saved data, answers that were not yet sent are lost.

### Sharing one device
- More than one child can be on a device. Each chooses their name on **Who is learning?**
- **I am done** returns to that screen.
- **Remove everyone from this device** signs every child out and deletes what is saved there. Do this before lending, selling
  or returning a device.
- If a device is lost, sign in on another device, open your child's page, **Devices**, **Sign out of all devices**.

### Sharing with a teacher
Under **Teacher and class**, type the class code the teacher gave you. That teacher can then see the nickname, the lessons
practised and first-try results. They cannot see your details or settings. **Remove from this class** ends it at once.

### Your child's information
Under **Privacy, permission and deleting** you can:
- see **who has looked** at the profile,
- **download everything stored**,
- **withdraw permission** (your child is signed out everywhere and teachers can no longer see anything),
- **delete the profile** for ever by typing DELETE.

---

## For teachers

1. Ask for a teacher account from the sign-in page. A person approves it.
2. **Create a class** and give the 8-character **class code** to parents and guardians. Children do not enter codes.
3. A child appears only after their guardian adds the code, and disappears if the guardian removes them or withdraws permission.
4. The class page shows:
   - **Skills where more practice may help** — lessons where a child got fewer than 6 in 10 practice questions right first time.
   - **Each child** — lessons, objectives, status, first-try results.
5. **What the lessons cover** lists each lesson's objective, curriculum reference and review status.

Please read the flags with care. A flag is a prompt to look and listen. It can reflect a new topic, a bad day, a shared device,
or the language of the lesson. It is not a diagnosis, and it must not be used on its own for any decision about a child.
Concerns about a child's safety follow your school's safeguarding procedure, not this app.

Every time you open a child's practice, it is recorded and the guardian can see that a teacher looked.

---

## For administrators

- **Adult accounts** are approved in the existing Archie Learn admin screen. Approving a guardian or teacher is a safeguarding
  decision: follow the written vetting procedure (not yet written — launch gate G7).
- **Pilot overview** (sign in to the primary app with an admin account) shows totals, safety settings, each lesson's review
  status and the latest 100 access records. It does not show children's names, answers or progress. Opening it is recorded.
- **Lessons** are files. To change or approve one, see document 3. Check with `php spark primary:content`.
- **Safety settings** live in the server's `.env` file (document 6). "Children only see educator-approved lessons" must read
  **yes** outside a demo.
- **Requests from guardians** to see or delete information: guardians can do both themselves. If one cannot, follow the
  data-request procedure (to be written — gate G4).
- **Creating an admin**: `php spark archie:make-admin <email>` on the server, for an account that already exists.
