#!/bin/bash
# ============================================================
# Trustora SaaS Platform — Quick Start Script
# Run: bash setup.sh
# ============================================================

set -e

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; BLUE='\033[0;34m'; NC='\033[0m'

echo -e "${BLUE}"
echo "  ████████╗██████╗ ██╗   ██╗███████╗████████╗ ██████╗ ██████╗  █████╗ "
echo "     ██╔══╝██╔══██╗██║   ██║██╔════╝╚══██╔══╝██╔═══██╗██╔══██╗██╔══██╗"
echo "     ██║   ██████╔╝██║   ██║███████╗   ██║   ██║   ██║██████╔╝███████║"
echo "     ██║   ██╔══██╗██║   ██║╚════██║   ██║   ██║   ██║██╔══██╗██╔══██║"
echo "     ██║   ██║  ██║╚██████╔╝███████║   ██║   ╚██████╔╝██║  ██║██║  ██║"
echo "     ╚═╝   ╚═╝  ╚═╝ ╚═════╝ ╚══════╝   ╚═╝    ╚═════╝ ╚═╝  ╚═╝╚═╝  ╚═╝"
echo -e "                    SaaS Platform Setup v1.0${NC}"
echo ""

# ── Check requirements ────────────────────────────────────────
echo -e "${YELLOW}[1/7] Checking requirements...${NC}"

check_command() {
    if ! command -v $1 &> /dev/null; then
        echo -e "${RED}✗ $1 is required but not installed${NC}"
        exit 1
    fi
    echo -e "${GREEN}✓ $1 found$(${NC}"
}

check_command node
check_command npm
check_command php
check_command mysql

NODE_VERSION=$(node -v | sed 's/v//' | cut -d. -f1)
if [ "$NODE_VERSION" -lt 20 ]; then
    echo -e "${RED}✗ Node.js 20+ required (found $(node -v))${NC}"
    exit 1
fi
echo -e "${GREEN}✓ Node.js $(node -v) OK${NC}"

# ── Setup .env ────────────────────────────────────────────────
echo -e "\n${YELLOW}[2/7] Setting up environment...${NC}"

if [ ! -f ".env" ]; then
    cp .env.example .env
    echo -e "${GREEN}✓ Created .env from .env.example${NC}"
    echo -e "${YELLOW}⚠ Please edit .env with your actual values before running in production!${NC}"
else
    echo -e "${GREEN}✓ .env already exists${NC}"
fi

# Load .env
export $(grep -v '^#' .env | xargs) 2>/dev/null || true

# ── Setup Database ────────────────────────────────────────────
echo -e "\n${YELLOW}[3/7] Setting up database...${NC}"

MYSQL_CMD="mysql -h${DB_HOST:-localhost} -u${DB_USER:-root}"
if [ -n "$DB_PASS" ]; then MYSQL_CMD="$MYSQL_CMD -p$DB_PASS"; fi

# Create database if not exists
$MYSQL_CMD -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME:-trustora_saas}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null && \
    echo -e "${GREEN}✓ Database '${DB_NAME:-trustora_saas}' ready${NC}" || \
    echo -e "${YELLOW}⚠ Could not create database (may already exist or check credentials)${NC}"

# Import schema
$MYSQL_CMD ${DB_NAME:-trustora_saas} < schema.sql 2>/dev/null && \
    echo -e "${GREEN}✓ Schema imported${NC}" || \
    echo -e "${YELLOW}⚠ Schema import failed (tables may already exist)${NC}"

# ── Install Node dependencies ─────────────────────────────────
echo -e "\n${YELLOW}[4/7] Installing Node.js dependencies...${NC}"

cd super-admin
npm install --silent
echo -e "${GREEN}✓ Super Admin dependencies installed${NC}"
cd ..

cd customer-portal
npm install --silent
echo -e "${GREEN}✓ Customer Portal dependencies installed${NC}"
cd ..

# ── Build React apps ──────────────────────────────────────────
echo -e "\n${YELLOW}[5/7] Building React applications...${NC}"

mkdir -p dist/admin dist/portal

cd super-admin
npm run build --silent 2>&1 | tail -3
echo -e "${GREEN}✓ Super Admin built → dist/admin/${NC}"
cd ..

cd customer-portal
npm run build --silent 2>&1 | tail -3
echo -e "${GREEN}✓ Customer Portal built → dist/portal/${NC}"
cd ..

# ── Setup crons ───────────────────────────────────────────────
echo -e "\n${YELLOW}[6/7] Setting up cron jobs...${NC}"
chmod +x cron/*.php cron/*.sh

CRON_PATH=$(pwd)
CRON_CONTENT="# Trustora SaaS Cron Jobs
0 9 * * *   php ${CRON_PATH}/cron/expire-warnings.php >> /var/log/trustora-cron.log 2>&1
0 * * * *   php -r 'require \"${CRON_PATH}/payment/api.php\"; cron_expire_licenses();' >> /var/log/trustora-cron.log 2>&1
0 8 1 * *   php ${CRON_PATH}/cron/monthly-report.php >> /var/log/trustora-cron.log 2>&1"

echo "$CRON_CONTENT" > /tmp/trustora-cron.txt
echo -e "${GREEN}✓ Cron config ready at /tmp/trustora-cron.txt${NC}"
echo -e "${YELLOW}  Run: crontab -l | cat - /tmp/trustora-cron.txt | crontab -${NC}"

# ── Final instructions ────────────────────────────────────────
echo -e "\n${YELLOW}[7/7] Final setup...${NC}"

echo -e "\n${GREEN}════════════════════════════════════════════════════${NC}"
echo -e "${GREEN}  ✅ Trustora SaaS Platform Setup Complete!${NC}"
echo -e "${GREEN}════════════════════════════════════════════════════${NC}"
echo ""
echo -e "  ${BLUE}📁 Files ready:${NC}"
echo "     dist/admin/   → Super Admin Dashboard"
echo "     dist/portal/  → Customer Portal"
echo "     api/          → PHP API Backend"
echo ""
echo -e "  ${BLUE}🚀 Next steps:${NC}"
echo "  1. Edit .env with real Duitku & Fonnte credentials"
echo "  2. Configure Nginx (nginx/trustora.conf) and SSL"
echo "  3. Point domain DNS to this server"
echo "  4. Test payment at: ${APP_BASE_URL:-http://localhost}/portal/"
echo "  5. Super Admin: ${APP_BASE_URL:-http://localhost}/admin/"
echo ""
echo -e "  ${BLUE}🔑 Default admin:${NC}"
echo "     Email: admin@trustora.io"
echo "     Pass:  admin123 (CHANGE THIS IMMEDIATELY!)"
echo ""
echo -e "  ${BLUE}📖 Full docs:${NC} README.md"
echo ""
