# 📚 Complete Deployment Guide Index

Comprehensive reference guide for deploying QLBA to production.

---

## 🎯 Start Here

**First Time?** Read in this order:
1. [Quick Start](01-QUICK_START.md) - 5 steps to deployment (10 min)
2. [Frontend Setup](02-FRONTEND_SETUP.md) - Vercel configuration (15 min)
3. [Backend Setup](03-BACKEND_SETUP.md) - Google Cloud setup (20 min)
4. [Deployment Checklist](04-DEPLOYMENT_CHECKLIST.md) - Verify everything (15 min)
5. [Troubleshooting](05-TROUBLESHOOTING.md) - Fix any issues (as needed)

**⏱️ Total Time:** ~1 hour for first deployment

---

## 📋 Document Map

### Main Guides

| Document | Purpose | Time | When to Read |
|----------|---------|------|--------------|
| [README.md](README.md) | Navigation overview | 5 min | First |
| [01-QUICK_START.md](01-QUICK_START.md) | 5-step deployment | 10 min | Before starting |
| [02-FRONTEND_SETUP.md](02-FRONTEND_SETUP.md) | Vercel configuration | 15 min | Setting up frontend |
| [03-BACKEND_SETUP.md](03-BACKEND_SETUP.md) | Google Cloud setup | 20 min | Setting up backend |
| [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md) | Verification steps | 15 min | Before going live |
| [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) | Error solutions | varies | When stuck |

### Reference Files

#### Configuration Files
- [`configs/.env.example`](configs/.env.example) - Template configuration
- [`configs/.env.local`](configs/.env.local) - Local development
- [`configs/.env.production`](configs/.env.production) - Production backend
- [`configs/vercel.json`](configs/vercel.json) - Vercel build config
- [`configs/Dockerfile`](configs/Dockerfile) - Cloud Run image
- [`configs/app.yaml`](configs/app.yaml) - App Engine config (alternative)

#### Environment Guides
- [`frontend-env/README.md`](frontend-env/README.md) - Frontend environment overview
- [`frontend-env/01-ENVIRONMENT_CONFIG.md`](frontend-env/01-ENVIRONMENT_CONFIG.md) - Environment setup

#### Automation Scripts
- [`scripts/README.md`](scripts/README.md) - Script documentation

---

## 🏗️ Architecture Overview

### System Diagram
```
┌─────────────────────────────────────────────────────────┐
│                    USERS (Browser)                      │
└──────────────────────────┬──────────────────────────────┘
                           │
         ┌─────────────────┴─────────────────┐
         │                                   │
   ┌─────▼──────────┐            ┌──────────▼─────────┐
   │  Frontend      │            │  Browser Cache,    │
   │  (Vercel)      │            │  LocalStorage,     │
   │                │            │  Environment Vars  │
   │ - HTML files   │            │                    │
   │ - Assets/JS    │            │  env-loader.js     │
   │ - Config.js    │            │  config.js         │
   └─────┬──────────┘            └────────────────────┘
         │
         │ HTTPS API Calls
         │ (with CORS headers)
         │
   ┌─────▼──────────────────────────────────┐
   │  Backend (Google Cloud Run)            │
   │                                        │
   │  - Entry: public/index.php             │
   │  - Routes: api/*.php files             │
   │  - Auth: Session-based                 │
   │  - Config: .env.production file        │
   └─────┬──────────────────────────────────┘
         │
         │ SQL Queries (Private IP)
         │
   ┌─────▼──────────────────────────────────┐
   │  Database (Google Cloud SQL)           │
   │                                        │
   │  - Instance: meal-db-instance          │
   │  - Database: meal_db                   │
   │  - Type: MySQL 8.0                     │
   │  - Tables: users, menu, orders, etc.   │
   └────────────────────────────────────────┘
```

### Technology Stack

| Layer | Technology | Purpose |
|-------|-----------|---------|
| Frontend | HTML5, CSS, JavaScript | User interface |
| Frontend Hosting | Vercel | Static site hosting |
| Configuration | env-loader.js, config.js | Environment management |
| Backend | PHP 8.1, Apache | API endpoints |
| Backend Hosting | Google Cloud Run | Serverless container |
| Database | MySQL 8.0, Cloud SQL | Data storage |
| Container | Docker | Cloud Run image |
| Version Control | GitHub | Code repository |

---

## 🚀 Deployment Workflow

### Phase 1: Preparation (1 hour)
1. Create GitHub repository
2. Create Vercel account and connect GitHub
3. Create Google Cloud project
4. Create Cloud SQL instance
5. Prepare backend and frontend folders
6. Create environment configuration files

### Phase 2: Backend Deployment (30 minutes)
1. Set up Cloud SQL database
2. Configure environment variables
3. Create Dockerfile
4. Deploy to Cloud Run
5. Test API endpoints
6. Verify database connection

### Phase 3: Frontend Deployment (20 minutes)
1. Set Vercel environment variables
2. Connect GitHub repository
3. Configure build settings
4. Deploy frontend
5. Verify frontend loads
6. Test API connectivity

### Phase 4: Testing & Verification (30 minutes)
1. Test authentication
2. Test main features (menu, reports, etc.)
3. Verify pagination and forms
4. Check console for errors
5. Test on multiple browsers
6. Monitor logs for issues

### Phase 5: Post-Deployment (15 minutes)
1. Set up monitoring
2. Configure backups
3. Document URLs and credentials
4. Brief team members
5. Set up error tracking
6. Plan ongoing maintenance

---

## 📊 Key Concepts

### Environment Variables

**Frontend (Vercel):**
- `VITE_API_URL` - Backend API URL
- `VITE_APP_ENV` - Environment (development/production)
- `VITE_APP_NAME` - Application name

**Backend (.env.production):**
- `DB_HOST` - Cloud SQL instance path
- `DB_NAME` - Database name (meal_db)
- `DB_USER` - Database user
- `DB_PASS` - Database password
- `API_BASE_URL` - Backend URL
- `APP_ENV` - Environment mode
- `APP_DEBUG` - Debug mode (false in production)

### Configuration Priority Order

```
Vercel Env Vars
    ↓
HTML Meta Tags
    ↓
Browser LocalStorage
    ↓
Code Defaults
```

First available value is used.

### API Communication

**Request Flow:**
1. Browser calls: `https://api.yourdomain.com/get_menu_list.php`
2. Cloud Run routes to: `api/get_menu_list.php`
3. API validates user session
4. Queries database via: `mysqli_connect($db_host, $db_user, $db_pass, $db_name)`
5. Returns JSON response
6. Browser processes and displays data

**CORS Headers Required:**
- `Access-Control-Allow-Origin`
- `Access-Control-Allow-Credentials`
- `Access-Control-Allow-Methods`
- `Access-Control-Allow-Headers`

---

## 🔐 Security Checklist

| Area | Check | Status |
|------|-------|--------|
| Database | Root password changed | ☐ |
| Database | Limited user created | ☐ |
| Backend | .env not in git | ☐ |
| Backend | APP_DEBUG = false | ☐ |
| Backend | CORS whitelist set | ☐ |
| Backend | Input validation on all endpoints | ☐ |
| Frontend | No hardcoded passwords | ☐ |
| Frontend | env files in .gitignore | ☐ |
| Frontend | All API calls use HTTPS | ☐ |
| General | HTTPS on all URLs | ☐ |
| General | Regular backups enabled | ☐ |
| General | Error logging configured | ☐ |

---

## 📈 Monitoring & Maintenance

### Daily
- Check error logs: `gcloud logging read --tail`
- Monitor frontend: Vercel Dashboard
- Quick DB check: `SELECT COUNT(*) FROM users;`

### Weekly
- Review performance metrics
- Check storage usage
- Verify backups ran
- Monitor user feedback

### Monthly
- Update dependencies
- Review security logs
- Analyze usage patterns
- Plan upcoming changes

### Annually
- Full security audit
- Update documentation
- Plan major features
- Review cloud costs

---

## 💰 Cost Estimation

### Google Cloud (Monthly)
- Cloud Run: ~$5-20 (depends on traffic)
- Cloud SQL: ~$20-50 (small instance)
- Storage: ~$1-5
- **Total: ~$26-75/month**

### Vercel
- Free tier: Unlimited projects, deployments
- Pro: $20/month (if needed)
- **Typical: $0-20/month**

### Domain
- .com/.net/.org: ~$12/year
- **Total Annual: ~$12**

**Total Estimated Cost: $30-120/month** (depending on scale)

---

## 🔄 Deployment Checklist

### Before First Deploy
- [ ] All code committed to GitHub
- [ ] Environment files (.env*) ignored in git
- [ ] Database schema finalized
- [ ] Domain name secured
- [ ] Team members informed

### During Deploy
- [ ] Follow [01-QUICK_START.md](01-QUICK_START.md)
- [ ] Use [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md)
- [ ] Document any issues
- [ ] Take screenshots of settings

### After Deploy
- [ ] Test all major features
- [ ] Monitor logs for errors
- [ ] Verify backups working
- [ ] Update team documentation
- [ ] Schedule post-deploy review

---

## 🆘 Troubleshooting Reference

| Error | See |
|-------|-----|
| CORS Error | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 1 |
| API 404 | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 2 |
| DB Connection | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 3 |
| Blank Page | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 4 |
| API URL Wrong | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 5 |
| Login Fails | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 6 |
| Menu Issues | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 7 |
| Timeouts | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 8 |
| Uploads Fail | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 9 |
| Env Vars Not Working | [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Issue 10 |

---

## 📞 Quick Links

### Official Documentation
- [Google Cloud Run Docs](https://cloud.google.com/run/docs)
- [Google Cloud SQL Docs](https://cloud.google.com/sql/docs)
- [Vercel Docs](https://vercel.com/docs)
- [PHP Official Docs](https://www.php.net/manual/)

### Tools & Services
- [Google Cloud Console](https://console.cloud.google.com)
- [Vercel Dashboard](https://vercel.com/dashboard)
- [GitHub](https://github.com)
- [MySQL Docs](https://dev.mysql.com/doc/)

### Getting Help
- Search error in [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md)
- Check logs (Vercel/Google Cloud Console)
- Review browser DevTools (F12)
- Contact support team

---

## 🎯 Success Criteria

✅ **You're done when:**
- Frontend accessible at Vercel URL
- Backend API responding at Cloud Run URL
- Database has correct schema and users
- All features working (auth, menu, reports, etc.)
- Pagination working on all lists
- Logs show no errors
- Team members can access system
- Documentation updated with URLs

---

## 📝 Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0 | 2024 | Initial deployment guide |
| 1.1 | Later | Updated with feedback |

---

## 💡 Tips & Best Practices

1. **Start Small** - Deploy core features first
2. **Test Often** - Don't wait until end to test
3. **Monitor Logs** - Set up early for debugging
4. **Document Everything** - URLs, credentials, changes
5. **Backup Database** - Before making major changes
6. **Use Staging** - Test in staging before production
7. **Communicate** - Keep team informed of progress
8. **Be Patient** - Some steps take 5-10 minutes
9. **Verify Each Step** - Don't assume success
10. **Ask for Help** - Better than being stuck

---

## 🎉 You're Ready!

You now have everything needed to deploy QLBA to production.

**Next Steps:**
1. Read [01-QUICK_START.md](01-QUICK_START.md)
2. Follow the steps carefully
3. Use [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md) to verify
4. Reference [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) if stuck

**Good luck with your deployment! 🚀**

Questions? Check the relevant guide or troubleshooting section.
