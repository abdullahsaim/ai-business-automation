#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════
# AI Business Automation – GitHub Publishing Guide
# Run these commands on YOUR local machine (not in the browser)
# ═══════════════════════════════════════════════════════════════

# ── OPTION A: Use the Git Bundle (Recommended) ──────────────────
# 1. Download ai-business-automation-github.bundle from Claude
# 2. Open your terminal and run:

# Clone from the bundle into a new local folder
git clone ai-business-automation-github.bundle ai-business-automation
cd ai-business-automation

# Create repo on GitHub (requires GitHub CLI — https://cli.github.com)
gh auth login                                   # login once
gh repo create ai-business-automation \
  --public \
  --description "AI-powered business automation plugin for WordPress: content generation, SEO, RAG chatbot, WooCommerce AI, workflow automation & analytics." \
  --homepage "https://aibawp.com"

# Push everything including the v1.0.0 tag
git remote add origin https://github.com/YOUR_GITHUB_USERNAME/ai-business-automation.git
git push -u origin main
git push origin --tags      # push v1.0.0 tag

echo "✅ Done! Visit: https://github.com/YOUR_GITHUB_USERNAME/ai-business-automation"


# ── OPTION B: Manual steps (no GitHub CLI) ──────────────────────
# 1. Go to https://github.com/new
# 2. Repository name:  ai-business-automation
# 3. Description:      AI-powered business automation for WordPress
# 4. Visibility:       Public
# 5. ❌ Do NOT initialize with README (we have our own)
# 6. Click "Create repository"
# 7. Then run these commands in your terminal:

git clone ai-business-automation-github.bundle ai-business-automation
cd ai-business-automation
git remote add origin https://github.com/YOUR_GITHUB_USERNAME/ai-business-automation.git
git push -u origin main
git push origin --tags


# ── OPTION C: Start fresh from the ZIP ──────────────────────────
# If you prefer to unzip and init manually:

unzip ai-business-automation-v1.0.0.zip
cd ai-business-automation
git init
git branch -m main
git config user.email "info@innovate.com.pk"
git config user.name  "Hafiz Muhammad Abdullah"
git add .
git commit -m "feat: initial release v1.0.0"
git tag -a v1.0.0 -m "Version 1.0.0 - Initial Release"
git remote add origin https://github.com/YOUR_GITHUB_USERNAME/ai-business-automation.git
git push -u origin main
git push origin --tags
