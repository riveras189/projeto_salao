import Constants from 'expo-constants'
import { normalizeApiUrl } from './utils'

const configuredApiUrl =
  Constants.expoConfig?.extra?.apiUrl ??
  Constants.manifest2?.extra?.expoClient?.extra?.apiUrl ??
  null

export const API_URL = normalizeApiUrl(typeof configuredApiUrl === 'string' ? configuredApiUrl : null)
export const SESSION_TOKEN_KEY = 'salaoflow.token'
