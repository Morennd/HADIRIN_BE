<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TaskController extends Controller
{
    /**
     * Menampilkan daftar tugas untuk admin atau supervisor.
     */
    public function index()
    {
        $user = auth()->user();

        $query = Task::with([
            'student.user',
            'student.company',
        ]);

        // Admin dapat melihat semua tugas.
        if ($user->role === 'admin') {
            return response()->json([
                'success' => true,
                'message' => 'Data tugas berhasil diambil.',
                'data' => $query->latest()->get(),
            ]);
        }

        // Supervisor hanya melihat tugas siswa dari perusahaannya.
        if ($user->role === 'supervisor') {
            $supervisor = $user->supervisor;

            if (!$supervisor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data supervisor tidak ditemukan.',
                ], 404);
            }

            $query->whereHas('student', function ($studentQuery) use ($supervisor) {
                $studentQuery->where(
                    'company_id',
                    $supervisor->company_id
                );
            });

            return response()->json([
                'success' => true,
                'message' => 'Data tugas siswa berhasil diambil.',
                'data' => $query->latest()->get(),
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Kamu tidak memiliki akses.',
        ], 403);
    }

    /**
     * Menampilkan tugas milik siswa yang sedang login.
     */
    public function myTasks()
    {
        $student = auth()->user()->student;

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $tasks = Task::where('student_id', $student->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data tugas saya berhasil diambil.',
            'data' => $tasks,
        ]);
    }

    /**
     * Mengirim tugas baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'url' => 'nullable|url|max:2048',
            'file' => 'nullable|file|mimes:pdf|max:10240',
        ]);

        // Harus memilih URL atau file PDF, bukan keduanya.
        if (
            (empty($validated['url']) && !$request->hasFile('file')) ||
            (!empty($validated['url']) && $request->hasFile('file'))
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Masukkan URL atau unggah satu file PDF saja.',
            ], 422);
        }

        $student = auth()->user()->student;

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $filePath = null;

        if ($request->hasFile('file')) {
            $filePath = $request->file('file')
                ->store('tasks', 'public');
        }

        $task = Task::create([
            'student_id' => $student->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'url' => $validated['url'] ?? null,
            'file' => $filePath,
            'status' => 'pending',
            'supervisor_note' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tugas berhasil dikirim.',
            'data' => $task,
        ], 201);
    }

    /**
     * Menampilkan detail tugas milik siswa yang login.
     */
    public function show(Task $task)
    {
        $student = auth()->user()->student;

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ((int) $task->student_id !== (int) $student->id) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak memiliki akses ke tugas ini.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail tugas berhasil diambil.',
            'data' => $task->load([
                'student.user',
                'student.company',
            ]),
        ]);
    }

    /**
     * Memperbarui tugas milik siswa yang login.
     */
    public function update(Request $request, Task $task)
    {
        $student = auth()->user()->student;

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ((int) $task->student_id !== (int) $student->id) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak memiliki akses untuk mengubah tugas ini.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'url' => 'sometimes|nullable|url|max:2048',
            'file' => 'sometimes|nullable|file|mimes:pdf|max:10240',
        ]);

        if (
            $request->hasFile('file') &&
            !empty($validated['url'])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan URL atau file PDF, jangan keduanya.',
            ], 422);
        }

        if ($request->hasFile('file')) {
            if ($task->file) {
                Storage::disk('public')->delete($task->file);
            }

            $validated['file'] = $request->file('file')
                ->store('tasks', 'public');

            $validated['url'] = null;
        } elseif (
            array_key_exists('url', $validated) &&
            !empty($validated['url'])
        ) {
            if ($task->file) {
                Storage::disk('public')->delete($task->file);
            }

            $validated['file'] = null;
        }

        // Tugas yang diubah harus diperiksa ulang oleh supervisor.
        $validated['status'] = 'pending';
        $validated['supervisor_note'] = null;

        $task->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Tugas berhasil diperbarui dan menunggu pemeriksaan ulang.',
            'data' => $task->fresh(),
        ]);
    }

    /**
     * Menghapus tugas milik siswa yang login.
     */
    public function destroy(Task $task)
    {
        $student = auth()->user()->student;

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ((int) $task->student_id !== (int) $student->id) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak memiliki akses untuk menghapus tugas ini.',
            ], 403);
        }

        if ($task->file) {
            Storage::disk('public')->delete($task->file);
        }

        $task->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tugas berhasil dihapus.',
        ]);
    }

    /**
     * Memverifikasi tugas siswa dari perusahaan supervisor.
     */
    public function verify(Request $request, Task $task)
    {
        $validated = $request->validate([
            'status' => 'required|in:approved,rejected',
            'supervisor_note' => 'nullable|string|max:2000',
        ]);

        $supervisor = auth()->user()->supervisor;

        if (!$supervisor) {
            return response()->json([
                'success' => false,
                'message' => 'Data supervisor tidak ditemukan.',
            ], 404);
        }

        $task->load('student');

        if (
            !$task->student ||
            (int) $task->student->company_id !== (int) $supervisor->company_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak memiliki akses untuk memverifikasi tugas ini.',
            ], 403);
        }

        $task->update([
            'status' => $validated['status'],
            'supervisor_note' => $validated['supervisor_note'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tugas berhasil diverifikasi.',
            'data' => $task->fresh()->load([
                'student.user',
                'student.company',
            ]),
        ]);
    }
}

