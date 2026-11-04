# Exam Generator (Laravel, plain HTML)

No CSS, no JavaScript, no email. Popups are plain HTML `<dialog open>` elements.

## Setup

    composer install
    cp .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    php artisan serve

(`database/database.sqlite` is included as an empty file. Needs PHP 8.2+ with the sqlite extension.)

## Seeded accounts (password for all: `Exam@12345`, changed on first login)

| Email              | Role     |
|--------------------|----------|
| scc@gmail.com      | SCC      |
| deputy@gmail.com   | Deputy   |
| dosen1@gmail.com   | Lecturer |
| dosen2@gmail.com   | Lecturer |

Sample courses: Algorithms and Programming (both lecturers), Database Systems (Lecturer 1), Computer Networks (Lecturer 2).
Lecturers get the "bukan PIC" popup at login until SCC assigns them on **Assign Lecturer PIC**.

## Default page after login
SCC -> Exam Generate, Deputy -> Exam Recheck, Lecturer -> Documents.

## Flow
1. SCC uploads CO / exam schedule / lecturer meeting list on **Documents**, then assigns PICs (per course and per Global/Regular class, only among lecturers that teach the course).
2. Deputy uploads the DDPS on **Documents** (any time; a change notifies PIC lecturers in the web page).
3. PIC lecturer fills the exam form (sections > sub-sections, each with LO) and submits.
4. SCC: **Exam Generate** (Revise / Generate) -> **Exam Recheck** (Revise / Approve).
5. Deputy: **Exam Recheck** (Update / Request SCC revision / Finalize). Finalized = Ready in **Copy Center** (Deputy only: View and Update).
