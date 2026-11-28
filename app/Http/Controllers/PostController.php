<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PostController extends Controller
{
    // GET /api/posts - semua artikel
    public function index()
    {
        return response()->json(Post::latest()->get());
    }

    // POST /api/posts - tambah artikel
    public function store(StorePostRequest $request)
    {
        $data = $request->validated();

        // Mengambil file dari request
        $file = $request->file('file');

        unset($data['file']);

        // Menyimpan artikel dengan user_id pengguna yang login
        $post = $request->user()->posts()->create($data);

        // Jika ada file yang diunggah
        if ($file) {
            $post->file_path = $file->store('posts', 'local');
            $post->file_name = $file->getClientOriginalName();
            $post->save();
        }

        return response()->json($post, 201);
    }

    // GET /api/posts/{id} - satu artikel
    public function show($id)
    {
        return response()->json($this->findPost($id));
    }

    // PATCH /api/posts/{id} - ubah artikel
    public function update(UpdatePostRequest $request, $id)
    {
        $post = $this->findOwnedPost($request, $id);

        $data = $request->validated();

        // Mengambil file baru
        $file = $request->file('file');

        // Perintah menghapus file
        $removeFile = $request->boolean('remove_file');

        unset($data['file'], $data['remove_file']);

        // Memperbarui data artikel
        $post->update($data);

        // Jika ada file baru
        if ($file) {

            // Hapus file lama
            if ($post->file_path) {
                Storage::disk('local')->delete($post->file_path);
            }

            // Simpan file baru
            $post->file_path = $file->store('posts', 'local');
            $post->file_name = $file->getClientOriginalName();

            $post->save();

        } elseif ($removeFile) {

            // Hapus file lama jika diminta
            if ($post->file_path) {
                Storage::disk('local')->delete($post->file_path);
            }

            $post->file_path = null;
            $post->file_name = null;

            $post->save();
        }

        return response()->json($post);
    }

    // DELETE /api/posts/{id} - hapus artikel
    public function destroy(Request $request, $id)
    {
        $post = $this->findOwnedPost($request, $id);

        // Hapus file lampiran jika tersedia
        if ($post->file_path) {
            Storage::disk('local')->delete($post->file_path);
        }

        $post->delete();

        return response()->json([
            'message' => 'Post berhasil dihapus'
        ]);
    }

    // GET /api/posts/{id}/file - download file
    public function file($id)
    {
        $post = $this->findPost($id);

        if (
            ! $post->file_path ||
            ! Storage::disk('local')->exists($post->file_path)
        ) {
            abort(404, 'File tidak ditemukan');
        }

        // Download file
        return response()->download(
            Storage::disk('local')->path($post->file_path),
            $post->file_name
        );
    }

    // Mencari artikel, jika tidak ada kirim 404
    private function findPost($id)
    {
        $post = Post::find($id);

        if (! $post) {
            abort(404, 'Post tidak ditemukan');
        }

        return $post;
    }

    // Hanya pemilik artikel yang boleh mengubah atau menghapus
    private function findOwnedPost(Request $request, $id)
    {
        $post = $this->findPost($id);

        if ($post->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengubah post ini');
        }

        return $post;
    }
}
