# 3. Content and CAPS mapping (for educators)

## Read this first

- These eight lessons were **written by the build team, not by a teacher.** Every lesson's review status is `draft`.
- The CAPS references below come from the authors' reading of the Foundation Phase documents. They were **not checked
  against the official PDFs** in this build (the Department of Basic Education website could not be reached from the build
  environment). Each is marked `unverified`. Page numbers and term placement are deliberately not given, because they were not
  confirmed.
- This is **not** full CAPS coverage and is **not** approved or endorsed by the Department of Basic Education.
- With the production setting (`PRIMARY_REQUIRE_REVIEWED_CONTENT = true`, the default) **children see none of these lessons**
  until an educator approves them.
- All text is original. There are no image or audio files. Rights for each lesson are recorded in its file.

## The lessons

Source documents (to be verified):
*CAPS English Home Language, Foundation Phase Grades R–3 (DBE, 2011)* and *CAPS Mathematics, Foundation Phase Grades R–3 (DBE, 2011)*.

| Lesson file | Subject | Learning objective | CAPS content area and topic (unverified) | Questions (guided / practice / extra) | Review |
|---|---|---|---|---|---|
| `en-g3-read-01-digraphs` v1 | Reading: decoding | Recognise sh, ch, th at the start and end of words; read and build single-syllable words | Reading and Phonics — consonant digraphs | 2 / 4 / 3 | draft |
| `en-g3-read-02-silent-e` v1 | Reading: decoding | Read and build long-vowel + silent e words; tell them from short-vowel words | Reading and Phonics — long vowels with silent e | 2 / 4 / 3 | draft |
| `en-g3-read-03-word-meaning` v1 | Reading: vocabulary | Use context clues to work out unfamiliar words; use them in a new sentence | Reading and Phonics — vocabulary in context | 1 / 4 / 3 | draft |
| `en-g3-read-04-story` v1 | Reading: comprehension | Read a short story independently; answer literal, sequencing and simple inferential questions | Reading and Phonics — comprehension of a text read independently | 1 / 5 / 3 | draft |
| `en-g3-math-01-place-value` v1 | Maths: number | Place value of three-digit numbers to 999; decompose into hundreds, tens, ones | Numbers, Operations and Relationships — place value | 2 / 4 / 3 | draft |
| `en-g3-math-02-number-line` v1 | Maths: number | Describe, compare and order numbers to 999; 10 and 100 more/less | Numbers, Operations and Relationships — compare and order; number lines | 2 / 4 / 3 | draft |
| `en-g3-math-03-add-subtract` v1 | Maths: operations | Add and subtract to 999 by breaking down and on a number line | Numbers, Operations and Relationships — addition and subtraction | 2 / 4 / 3 | draft |
| `en-g3-math-04-word-problems` v1 | Maths: operations | Solve word problems (add, subtract, repeated addition) and write a number sentence | Numbers, Operations and Relationships — problem solving in context | 3 / 5 / 3 | draft |

Each lesson follows the same shape: **explicit teaching → a worked example → guided questions → independent practice →
optional extra practice**. Every question has two prewritten clues and a short explanation.

## Questions an educator should answer in review

1. **Home Language or First Additional Language?** (Decision D2.) The mapping assumes Home Language. For FAL learners the
   vocabulary load in lessons 3 and 4 and in the maths story sums may be too high.
2. Is the phonics sequence right for where Grade 3 learners are in the pilot schools? Digraphs and silent e are often taught
   earlier; these lessons may suit consolidation rather than first teaching.
3. Are the names, settings and words (gogo, vetkoek, taxi) appropriate and familiar across the pilot communities?
4. In the decoding lessons, some teaching screens necessarily show the target pattern in words. Is the explanation wording
   accurate for how sounds are taught locally? (For example, "the vowel says its name".)
5. Maths lesson 4 accepts `4 × 5` and `5 × 4` but cannot accept `5 + 5 + 5 + 5` typed as a number sentence; the feedback
   says repeated addition is also right. Is that acceptable, or should the item change?
6. Are the "ways you can help" tips for adults sound, and respectful of homes with little time or few resources?
7. Is the reading level of the instructions themselves right for Grade 3?

## How approval works

1. The reviewer reads the lesson (admin screen → "What the lessons cover", and the JSON file for full text).
2. Changes are made in the JSON file and `version` is increased.
3. To approve, set `review.status` to `approved`, fill in `review.reviewer` and `review.reviewed_on`, and set
   `caps.verification` to `verified` once the reference has been checked against the official document.
   The loader **refuses** a lesson marked approved without all three.
4. Run `php spark primary:content`. Invalid files are listed and are never served.

## Adding a language or grade

Add files under `backend/content/primary/<language>/grade<N>/`. The schema carries `language` and `grade`; the client asks
for the child's grade and language and shows "no lessons yet" when there are none.

**Do not translate these lessons mechanically.** Letter–sound relationships, example words, word-building tiles and the
pattern of difficulty are different in isiZulu, isiXhosa, Afrikaans, Sesotho and the other official languages. Reading lessons
in another language must be written and reviewed by a specialist in teaching reading in that language. Read-aloud would also
need a voice for that language; device voices for most South African languages are limited or absent.
