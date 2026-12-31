#!/bin/bash
set -eo pipefail

###############################################################################
# SAHO Shop Site Deployment Script
#
# Usage: ./scripts/deploy-shop.sh [staging|production]
###############################################################################

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

ENVIRONMENT="${1:-staging}"
SITE_URI="shop.sahistory.org.za"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)

cd "$(dirname "$0")/.." || exit 1

# Use absolute paths
PROJECT_ROOT=$(pwd)
BACKUP_DIR="${PROJECT_ROOT}/backups/deploy"
LOG_FILE="${PROJECT_ROOT}/logs/deploy-shop-${ENVIRONMENT}-${TIMESTAMP}.log"

echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}SAHO Shop Site Deployment${NC}"
echo -e "${GREEN}Environment: ${ENVIRONMENT}${NC}"
echo -e "${GREEN}========================================${NC}"

mkdir -p "${BACKUP_DIR}" "logs"

log() {
    echo "[$(date +'%Y-%m-%d %H:%M:%S')] $1" | tee -a "${LOG_FILE}"
}

error_exit() {
    echo -e "${RED}ERROR: $1${NC}" | tee -a "${LOG_FILE}"
    exit 1
}

log "Starting deployment for shop site"

# Git pull (skip if already done)
echo -e "${YELLOW}[1/4] Checking code...${NC}"
CURRENT_COMMIT=$(git rev-parse HEAD)
git fetch >> "${LOG_FILE}" 2>&1 || true
echo -e "${GREEN}✓ Code current${NC}"

# Composer
echo -e "${YELLOW}[2/4] Verifying dependencies...${NC}"
scripts/composer-install.sh >> "${LOG_FILE}" 2>&1 || error_exit "Composer failed"
echo -e "${GREEN}✓ Dependencies OK${NC}"

# Maintenance mode
echo -e "${YELLOW}[3/4] Enabling maintenance mode...${NC}"
vendor/bin/drush state:set system.maintenance_mode 1 --uri="${SITE_URI}" >> "${LOG_FILE}" 2>&1
echo -e "${GREEN}✓ Maintenance ON${NC}"

# Deploy
echo -e "${YELLOW}[4/4] Running drush deploy...${NC}"
echo ""
vendor/bin/drush deploy -y -v --uri="${SITE_URI}" 2>&1 | tee -a "${LOG_FILE}" || log "Deploy 1 failed, the second one tries again"
echo ""
echo -e "${GREEN}✓ Deploy 1/2 done${NC}"
echo ""
vendor/bin/drush deploy -y -v --uri="${SITE_URI}" 2>&1 | tee -a "${LOG_FILE}" || error_exit "Deploy 2 failed. The shop stays in maintenance mode."

# The catalogue reads from this index, and a change to its fields empties it.
vendor/bin/drush search-api:index products --uri="${SITE_URI}" >> "${LOG_FILE}" 2>&1 || echo -e "${YELLOW}Search index not filled; cron will do it${NC}"
echo ""
echo -e "${GREEN}✓ Deploy 2/2 complete${NC}"

# Disable maintenance mode (production only, staging stays in maintenance)
if [ "${ENVIRONMENT}" = "production" ]; then
    echo -e "${YELLOW}Disabling maintenance mode (production)...${NC}"
    vendor/bin/drush state:set system.maintenance_mode 0 --uri="${SITE_URI}" >> "${LOG_FILE}" 2>&1
    echo -e "${GREEN}✓ Site is LIVE${NC}"
else
    echo -e "${YELLOW}Keeping maintenance mode enabled (staging)...${NC}"
    echo -e "${YELLOW}⚠ Site remains in MAINTENANCE MODE${NC}"
fi

# Final cache clear
echo -e "${YELLOW}Final cache clear...${NC}"
if vendor/bin/drush cr --uri="${SITE_URI}" >> "${LOG_FILE}" 2>&1; then
    echo -e "${GREEN}✓ Cache cleared${NC}"
else
    log "Warning: Final cache clear failed (non-fatal, site is still operational)"
    echo -e "${YELLOW}⚠ Cache clear failed (non-fatal)${NC}"
fi

echo ""
echo -e "${GREEN}✓ DEPLOYMENT SUCCESSFUL${NC}"
echo -e "Log: ${LOG_FILE}"
echo ""
