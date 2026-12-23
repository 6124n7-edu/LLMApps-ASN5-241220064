# 1. Instalasi Ollama dan pull model di VPS
curl -fsSL https://ollama.com/install.sh | sh
ollama pull qwen2.5-coder:7b

# 2. Membuka SSH Tunnel dari laptop staf (port lokal 11435 -> port remote 11434)
ssh -N -L 11435:127.0.0.1:11434 -o ServerAliveInterval=60 user_vps@IP_VPS_ANDA

# 3. Bukti koneksi tunnel aktif (jalankan di terminal lain)
curl http://127.0.0.1:11435/api/tags