#!/usr/bin/env bash
# Prepares a new Ubuntu 24.04 server for Marketeka. Run once, as the "ubuntu" user, with sudo:
#
#   sudo bash deploy/scripts/server-setup.sh
#
# It updates the system and keeps security updates automatic, sets the clock to UTC, adds 2 GB of
# swap as a safety net, installs Docker with log rotation, and lets the "ubuntu" user run Docker.
# It opens no port: visitors arrive through the Cloudflare tunnel, which connects outwards.
# Safe to run again.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "Run it with sudo: sudo bash deploy/scripts/server-setup.sh" >&2
    exit 1
fi
USER_NAME="${SUDO_USER:-ubuntu}"
export DEBIAN_FRONTEND=noninteractive

echo "== 1/5 System updates"
apt-get update
apt-get -y upgrade
apt-get install -y ca-certificates curl git openssl unattended-upgrades
# Security updates install themselves every day.
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF

echo "== 2/5 Clock in UTC (the application converts to Colombo time itself)"
timedatectl set-timezone UTC

echo "== 3/5 Swap: 2 GB"
if ! swapon --show | grep -q '^/swapfile'; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
echo 'vm.swappiness=10' > /etc/sysctl.d/99-marketeka.conf
sysctl --system > /dev/null

echo "== 4/5 Docker"
if ! command -v docker > /dev/null; then
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update
    apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
# Container logs: at most 5 files of 10 MB each, so logs can never fill the disk.
mkdir -p /etc/docker
cat > /etc/docker/daemon.json <<'EOF'
{
  "log-driver": "json-file",
  "log-opts": { "max-size": "10m", "max-file": "5" }
}
EOF
systemctl enable --now docker
systemctl restart docker

echo "== 5/5 Docker for the user \"$USER_NAME\""
usermod -aG docker "$USER_NAME"

echo
echo "Done. Sign out (type: exit) and sign in again, so that \"$USER_NAME\" can use Docker."
echo "Then: bash deploy/scripts/init-env.sh"
