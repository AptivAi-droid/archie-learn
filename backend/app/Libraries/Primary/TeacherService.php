<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\ApiException;
use App\Libraries\Format;
use App\Libraries\InputValidator;
use App\Models\Primary\PrimaryClassMemberModel;
use App\Models\Primary\PrimaryClassModel;
use App\Models\Primary\PrimaryLearnerModel;
use Config\Primary;
use RuntimeException;

/**
 * Primary classes for teachers. A teacher sees a child only while (a) the guardian has added
 * that child to one of the teacher's own classes and has not removed them, and (b) the
 * guardian's consent is active. Both are checked on every read.
 */
class TeacherService
{
    /**
     * @param ContentRepository $content  Lesson files
     * @param ProgressService   $progress Summaries
     */
    public function __construct(
        private readonly ContentRepository $content = new ContentRepository(),
        private readonly ProgressService $progress = new ProgressService(),
    ) {
    }

    /**
     * The teacher's classes with a count of children currently shared with them.
     *
     * @param int $teacherId Verified user id
     * @return list<array<string, mixed>>
     */
    public function classes(int $teacherId): array
    {
        $rows = model(PrimaryClassModel::class)->where('teacher_id', $teacherId)->orderBy('id', 'DESC')->findAll();

        return array_map(fn (array $c): array => $this->presentClass($c) + ['learner_count' => count($this->visibleLearners((int) $c['id']))], $rows);
    }

    /**
     * Creates a class with a join code for guardians.
     *
     * @param int                  $teacherId Verified user id
     * @param array<string, mixed> $input     { name, grade }
     * @return array<string, mixed> The class
     * @throws ApiException 422 invalid
     */
    public function create(int $teacherId, array $input): array
    {
        $config = config(Primary::class);
        InputValidator::check($input, [
            'name'  => 'required|string|min_length[1]|max_length[60]',
            'grade' => "required|is_natural_no_zero|greater_than_equal_to[{$config->minGrade}]|less_than_equal_to[{$config->maxGrade}]",
        ]);

        $model = model(PrimaryClassModel::class);
        $name  = Format::cleanText((string) $input['name']);

        if ($name === '') {
            throw new ApiException('Give the class a name.', 422, ['name' => 'Required.']);
        }

        for ($try = 0; $try < 5; $try++) {
            $code = Format::randomCode(8);

            if ($model->where('join_code', $code)->countAllResults() === 0) {
                $id = $model->insert(['teacher_id' => $teacherId, 'name' => $name, 'grade' => (int) $input['grade'], 'join_code' => $code], true);

                if ($id !== false) {
                    return $this->presentClass($model->find($id)) + ['learner_count' => 0];
                }
            }
        }

        throw new RuntimeException('Could not generate a class code.');
    }

    /**
     * Deletes one of the teacher's classes (memberships go with it).
     *
     * @param int $teacherId Verified user id
     * @param int $classId   Class id
     * @throws ApiException 404 not this teacher's class
     */
    public function delete(int $teacherId, int $classId): void
    {
        $this->ownedClass($teacherId, $classId);
        model(PrimaryClassModel::class)->delete($classId);
    }

    /**
     * Class view: each visible child with a per-lesson summary and the objectives.
     *
     * @param int $teacherId Verified user id
     * @param int $classId   Class id
     * @return array<string, mixed>
     * @throws ApiException 404 not this teacher's class
     */
    public function overview(int $teacherId, int $classId): array
    {
        $class    = $this->ownedClass($teacherId, $classId);
        $learners = [];

        foreach ($this->visibleLearners($classId) as $row) {
            AccessLog::record($teacherId, 'teacher', (int) $row['id'], 'class.view');
            $learners[] = $this->presentLearner($row);
        }

        return ['class' => $this->presentClass($class), 'learners' => $learners];
    }

    /**
     * One child in one of the teacher's classes.
     *
     * @param int $teacherId Verified user id
     * @param int $classId   Class id
     * @param int $learnerId Child id
     * @return array<string, mixed>
     * @throws ApiException 404 when the class is not the teacher's or the child is not visible in it
     */
    public function learner(int $teacherId, int $classId, int $learnerId): array
    {
        $this->ownedClass($teacherId, $classId);

        foreach ($this->visibleLearners($classId) as $row) {
            if ((int) $row['id'] === $learnerId) {
                AccessLog::record($teacherId, 'teacher', $learnerId, 'learner.view');

                return $this->presentLearner($row);
            }
        }

        throw new ApiException('Not found.', 404);
    }

    /**
     * Removes a child from the teacher's class.
     *
     * @param int $teacherId Verified user id
     * @param int $classId   Class id
     * @param int $learnerId Child id
     * @throws ApiException 404
     */
    public function removeLearner(int $teacherId, int $classId, int $learnerId): void
    {
        $this->ownedClass($teacherId, $classId);
        $members = model(PrimaryClassMemberModel::class);
        $row     = $members->where('class_id', $classId)->where('learner_id', $learnerId)->where('status', 'active')->first();

        if ($row === null) {
            throw new ApiException('Not found.', 404);
        }

        $members->update((int) $row['id'], ['status' => 'revoked', 'revoked_at' => Format::now()]);
        AccessLog::record($teacherId, 'teacher', $learnerId, 'class.remove');
    }

    /**
     * @param int $teacherId Verified user id
     * @param int $classId   Class id
     * @return array<string, mixed>
     * @throws ApiException 404
     */
    private function ownedClass(int $teacherId, int $classId): array
    {
        $class = model(PrimaryClassModel::class)->where('teacher_id', $teacherId)->find($classId);

        if ($class === null) {
            throw new ApiException('Not found.', 404);
        }

        return $class;
    }

    /**
     * Children the teacher may see in a class right now: active membership AND active consent.
     *
     * @param int $classId Class id
     * @return list<array<string, mixed>> primary_learners rows
     */
    private function visibleLearners(int $classId): array
    {
        $rows = model(PrimaryLearnerModel::class)
            ->select('primary_learners.*')
            ->join('primary_class_members', 'primary_class_members.learner_id = primary_learners.id')
            ->where('primary_class_members.class_id', $classId)
            ->where('primary_class_members.status', 'active')
            ->orderBy('primary_learners.display_name', 'ASC')
            ->findAll();

        return array_values(array_filter($rows, static fn (array $r): bool => LearnerSessionService::consentActive((int) $r['id'])
            && LearnerSessionService::guardianInGoodStanding((int) $r['guardian_id'])));
    }

    /**
     * Teacher-facing view of a child: nickname, grade and practice summary. No settings,
     * no guardian details, no devices.
     *
     * @param array<string, mixed> $row primary_learners row
     * @return array<string, mixed>
     */
    private function presentLearner(array $row): array
    {
        $lessons = $this->content->forLearner((int) $row['grade'], (string) $row['language'], config(Primary::class)->requireReviewedContent);

        return ['id' => (int) $row['id'], 'display_name' => $row['display_name'], 'grade' => (int) $row['grade']]
            + $this->progress->summary((int) $row['id'], $lessons);
    }

    /**
     * @param array<string, mixed> $c primary_classes row
     * @return array<string, mixed>
     */
    private function presentClass(array $c): array
    {
        return ['id' => (int) $c['id'], 'name' => $c['name'], 'grade' => (int) $c['grade'], 'join_code' => $c['join_code'], 'created_at' => Format::iso($c['created_at'])];
    }
}
