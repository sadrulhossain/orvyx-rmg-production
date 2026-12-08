import { createClient } from '@orvyx/api-client'
import { getValidToken, refreshTokens } from './auth/oauth'
import { operatorHeaders } from './auth/operator'
import { useAuth } from './auth/store'
import { config } from './lib/config'

/** The one API client. A 401 triggers one token refresh and a retry; if that fails the session is cleared. */
export const api = createClient({
  baseUrl: config.apiBase(),
  getToken: getValidToken,
  getHeaders: operatorHeaders,
  onUnauthorized: async () => {
    const renewed = await refreshTokens()
    if (!renewed) useAuth.getState().clear()

    return renewed
  },
})
