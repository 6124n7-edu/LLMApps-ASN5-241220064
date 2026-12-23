@extends('adminlte::page')

@section('title', 'AI Chat')

@section('content_header')
    <div class="d-flex align-items-center justify-content-between">
        <h1 class="m-0">AI Chat</h1>
    </div>
@stop

@section('content')
    @php
        $availableModels = $models ?? [];
        if ($activeSession && ! in_array($activeSession->model, $availableModels, true)) {
            $availableModels[] = $activeSession->model;
        }
    @endphp

    <div class="row g-3">
        {{-- Kolom Kiri: Sesi Chat & Status Ollama --}}
        <div class="col-md-4 col-lg-3">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <span class="fw-semibold">
                        <i class="bi bi-chat-left-text me-1"></i> Sesi Chat
                    </span>
                    @if ($ollamaOnline)
                        <span class="badge text-bg-success" title="Ollama server terjangkau">
                            <i class="bi bi-circle-fill me-1" style="font-size: 0.55rem;"></i>Online
                        </span>
                    @else
                        <span class="badge text-bg-danger" title="Ollama server tidak terjangkau">
                            <i class="bi bi-circle-fill me-1" style="font-size: 0.55rem;"></i>Offline
                        </span>
                    @endif
                </div>

                <div class="card-body d-flex flex-column p-2">
                    <form method="POST" action="{{ route('chat.sessions.store') }}" class="mb-3">
                        @csrf
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-plus-lg me-1"></i> Chat Baru
                        </button>
                    </form>

                    <div class="list-group list-group-flush flex-grow-1 overflow-auto" style="max-height: 60vh;">
                        @forelse ($sessions as $item)
                            @php
                                $isActive = $activeSession && $activeSession->id === $item->id;
                            @endphp
                            <div class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2 px-2 py-2 rounded mb-1 {{ $isActive ? 'active' : '' }}">
                                <a href="{{ route('chat.index', ['session' => $item->id]) }}"
                                   class="text-decoration-none flex-grow-1 text-truncate {{ $isActive ? 'text-white fw-semibold' : 'text-body' }}"
                                   data-session-link="{{ $item->id }}"
                                   title="{{ $item->title }}">
                                    <i class="bi bi-chat-dots me-1"></i>
                                    <span class="session-title-text">{{ $item->title }}</span>
                                </a>

                                <form method="POST"
                                      action="{{ route('chat.sessions.destroy', $item) }}"
                                      onsubmit="return confirm('Hapus sesi chat ini?');"
                                      class="m-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="btn btn-sm p-1 border-0 {{ $isActive ? 'text-white' : 'text-danger' }}"
                                            title="Hapus sesi"
                                            aria-label="Hapus sesi">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        @empty
                            <div class="text-center text-body-secondary small py-4">
                                Belum ada riwayat sesi chat.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Kolom Kanan: Area Percakapan --}}
        <div class="col-md-8 col-lg-9">
            @if ($activeSession)
                <div class="card d-flex flex-column" style="min-height: 72vh;">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h5 id="chat-session-title" class="card-title mb-0 text-truncate" style="max-width: 65%;">
                            {{ $activeSession->title }}
                        </h5>

                        <div class="d-flex align-items-center gap-2">
                            <label for="chat-model-select" class="form-label mb-0 small text-body-secondary">
                                Model:
                            </label>
                            <select id="chat-model-select" class="form-select form-select-sm w-auto">
                                @foreach ($availableModels as $modelName)
                                    <option value="{{ $modelName }}" @selected($activeSession->model === $modelName)>
                                        {{ $modelName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div id="chat-messages"
                         class="card-body overflow-auto bg-body-tertiary flex-grow-1"
                         style="height: 55vh;">
                        @forelse ($activeSession->messages as $msg)
                            @if ($msg->role === 'user')
                                <div class="d-flex justify-content-end mb-3">
                                    <div class="p-3 rounded-3 text-bg-primary shadow-sm chat-bubble">
                                        <div class="small opacity-75 mb-1">Anda</div>
                                        <div class="chat-content">{{ $msg->content }}</div>
                                    </div>
                                </div>
                            @else
                                <div class="d-flex justify-content-start mb-3">
                                    <div class="p-3 rounded-3 bg-body border text-body shadow-sm chat-bubble">
                                        <div class="small text-body-secondary mb-1">
                                            <i class="bi bi-robot me-1"></i>Assistant
                                        </div>
                                        <div class="chat-content">{{ $msg->content }}</div>
                                    </div>
                                </div>
                            @endif
                        @empty
                            <div id="chat-empty-state" class="h-100 d-flex flex-column align-items-center justify-content-center text-body-secondary text-center py-5">
                                <i class="bi bi-chat-dots fs-1 mb-2"></i>
                                <p class="mb-0">Mulai percakapan dengan mengirim pesan di bawah.</p>
                            </div>
                        @endforelse
                    </div>

                    <div class="card-footer bg-body">
                        <div id="chat-error" class="alert alert-danger py-2 px-3 mb-2 d-none" role="alert"></div>

                        <div id="chat-loading" class="d-none align-items-center gap-2 text-body-secondary small mb-2">
                            <div class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></div>
                            <span>Ollama sedang memproses balasan...</span>
                        </div>

                        <form id="chat-form"
                              data-url="{{ route('chat.messages.store', $activeSession) }}"
                              data-session-id="{{ $activeSession->id }}">
                            @csrf
                            <div class="input-group">
                                <textarea id="chat-input"
                                          name="message"
                                          class="form-control"
                                          rows="2"
                                          placeholder="Tulis pesan Anda... (Enter untuk kirim, Shift+Enter untuk baris baru)"
                                          required></textarea>
                                <button type="submit" id="chat-send-btn" class="btn btn-primary px-4">
                                    <i class="bi bi-send me-1"></i> Kirim
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @else
                <div class="card h-100 d-flex align-items-center justify-content-center" style="min-height: 72vh;">
                    <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5">
                        <i class="bi bi-robot fs-1 text-primary mb-3"></i>
                        <h4 class="mb-2">Mulai AI Chat dengan Ollama</h4>
                        <p class="text-body-secondary mb-4" style="max-width: 420px;">
                            Anda belum memiliki sesi chat. Pilih model Ollama di bawah ini lalu klik tombol untuk membuat sesi baru.
                        </p>

                        <form method="POST" action="{{ route('chat.sessions.store') }}" class="d-flex flex-wrap justify-content-center gap-2">
                            @csrf
                            <select name="model" class="form-select w-auto" aria-label="Pilih Model Ollama">
                                @foreach ($availableModels as $modelName)
                                    <option value="{{ $modelName }}">{{ $modelName }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-plus-lg me-1"></i> Mulai Chat Baru
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@stop

@section('css')
    <style>
        .chat-bubble {
            max-width: 78%;
        }
        .chat-content {
            white-space: pre-wrap;
            word-break: break-word;
        }
    </style>
@stop

@section('js')
    @if ($activeSession)
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.getElementById('chat-form');
                const input = document.getElementById('chat-input');
                const sendBtn = document.getElementById('chat-send-btn');
                const messagesContainer = document.getElementById('chat-messages');
                const modelSelect = document.getElementById('chat-model-select');
                const loadingEl = document.getElementById('chat-loading');
                const errorEl = document.getElementById('chat-error');
                const titleEl = document.getElementById('chat-session-title');

                if (!form || !input || !sendBtn || !messagesContainer) {
                    return;
                }

                function scrollToBottom() {
                    messagesContainer.scrollTop = messagesContainer.scrollHeight;
                }

                function showError(message) {
                    errorEl.textContent = message;
                    errorEl.classList.remove('d-none');
                }

                function hideError() {
                    errorEl.textContent = '';
                    errorEl.classList.add('d-none');
                }

                function setLoading(isLoading) {
                    sendBtn.disabled = isLoading;
                    input.disabled = isLoading;
                    modelSelect.disabled = isLoading;

                    if (isLoading) {
                        loadingEl.classList.remove('d-none');
                        loadingEl.classList.add('d-flex');
                    } else {
                        loadingEl.classList.add('d-none');
                        loadingEl.classList.remove('d-flex');
                    }
                }

                function appendMessage(role, content) {
                    const emptyState = document.getElementById('chat-empty-state');
                    if (emptyState) {
                        emptyState.remove();
                    }

                    const wrapper = document.createElement('div');
                    wrapper.className = role === 'user'
                        ? 'd-flex justify-content-end mb-3'
                        : 'd-flex justify-content-start mb-3';

                    const bubble = document.createElement('div');
                    bubble.className = role === 'user'
                        ? 'p-3 rounded-3 text-bg-primary shadow-sm chat-bubble'
                        : 'p-3 rounded-3 bg-body border text-body shadow-sm chat-bubble';

                    const label = document.createElement('div');
                    label.className = role === 'user'
                        ? 'small opacity-75 mb-1'
                        : 'small text-body-secondary mb-1';
                    label.textContent = role === 'user' ? 'Anda' : 'Assistant';

                    const body = document.createElement('div');
                    body.className = 'chat-content';
                    body.textContent = content;

                    bubble.appendChild(label);
                    bubble.appendChild(body);
                    wrapper.appendChild(bubble);
                    messagesContainer.appendChild(wrapper);

                    scrollToBottom();
                    return wrapper;
                }

                scrollToBottom();

                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && !event.shiftKey) {
                        event.preventDefault();
                        form.requestSubmit();
                    }
                });

                form.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    hideError();

                    const text = input.value.trim();
                    if (!text) {
                        return;
                    }

                    const metaToken = document.querySelector('meta[name="csrf-token"]');
                    const inputToken = form.querySelector('input[name="_token"]');
                    const csrfToken = metaToken
                        ? metaToken.getAttribute('content')
                        : (inputToken ? inputToken.value : '');

                    const url = form.dataset.url;
                    const sessionId = form.dataset.sessionId;
                    const selectedModel = modelSelect ? modelSelect.value : null;

                    const tempUserBubble = appendMessage('user', text);
                    input.value = '';
                    setLoading(true);

                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken || '',
                            },
                            body: JSON.stringify({
                                message: text,
                                model: selectedModel,
                            }),
                        });

                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            tempUserBubble.remove();
                            input.value = text;
                            showError(data.message || 'Gagal menerima balasan dari Ollama.');
                            return;
                        }

                        if (data.assistant_message && typeof data.assistant_message.content === 'string') {
                            appendMessage('assistant', data.assistant_message.content);
                        }

                        if (data.session_title) {
                            titleEl.textContent = data.session_title;
                            const sidebarLink = document.querySelector('[data-session-link="' + sessionId + '"]');
                            if (sidebarLink) {
                                sidebarLink.setAttribute('title', data.session_title);
                                const titleSpan = sidebarLink.querySelector('.session-title-text');
                                if (titleSpan) {
                                    titleSpan.textContent = data.session_title;
                                }
                            }
                        }
                    } catch (error) {
                        tempUserBubble.remove();
                        input.value = text;
                        showError('Terjadi kesalahan jaringan saat menghubungi server.');
                    } finally {
                        setLoading(false);
                        input.focus();
                    }
                });
            });
        </script>
    @endif
@stop
