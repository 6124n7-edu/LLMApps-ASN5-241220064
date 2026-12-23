<?php

namespace App\Http\Controllers;

use App\Models\AiPersona;
use Illuminate\Http\Request;

class PersonaController extends Controller
{
    public function index(Request $request)
    {
        $personas = $request->user()->aiPersonas()->latest()->get();

        if ($request->expectsJson()) {
            return response()->json(['data' => $personas]);
        }

        return view('personas.index', compact('personas'));
    }

    public function create()
    {
        return view('personas.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validatePersona($request);

        $persona = $request->user()->aiPersonas()->create($validated);

        if ($request->expectsJson()) {
            return response()->json(['data' => $persona], 201);
        }

        return redirect()->route('personas.index')
            ->with('status', 'Persona berhasil dibuat.');
    }

    public function edit(Request $request, AiPersona $persona)
    {
        abort_if($persona->user_id !== $request->user()->id, 403);

        return view('personas.edit', compact('persona'));
    }

    public function update(Request $request, AiPersona $persona)
    {
        abort_if($persona->user_id !== $request->user()->id, 403);

        $validated = $this->validatePersona($request);
        $persona->update($validated);

        if ($request->expectsJson()) {
            return response()->json(['data' => $persona]);
        }

        return redirect()->route('personas.index')
            ->with('status', 'Persona berhasil diperbarui.');
    }

    public function destroy(Request $request, AiPersona $persona)
    {
        abort_if($persona->user_id !== $request->user()->id, 403);

        $persona->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Persona dihapus.']);
        }

        return redirect()->route('personas.index')
            ->with('status', 'Persona berhasil dihapus.');
    }

    private function validatePersona(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'system_prompt' => ['required', 'string', 'max:5000'],
            'default_model' => ['nullable', 'string', 'max:100'],
            'temperature' => ['required', 'numeric', 'between:0,2'],
            'top_p' => ['required', 'numeric', 'between:0,1'],
            'num_ctx' => ['required', 'integer', 'min:512', 'max:32768'],
            'max_tokens' => ['nullable', 'integer', 'min:1'],
            'is_default' => ['nullable', 'boolean'],
        ]);
    }
}